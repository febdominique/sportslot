<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreWalkInBookingRequest;
use App\Http\Requests\Admin\UpdateAdminBookingStatusRequest;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $rawDate = trim((string) $request->query('date', ''));
        $date = $this->parseValidDate($rawDate);
        $fieldId = (string) $request->query('field_id', '');
        $needsReview = $request->boolean('needs_review');
        $search = trim((string) $request->query('search', ''));

        $bookings = Booking::query()
            ->with(['user:id,name,email', 'field:id,name', 'latestPayment'])
            ->when(in_array($status, BookingStatus::values(), true), fn ($q) => $q->where('status', $status))
            ->when($date !== null, fn ($q) => $q->where('booking_date', $date))
            ->when($fieldId !== '' && ctype_digit($fieldId), fn ($q) => $q->where('field_id', (int) $fieldId))
            ->when($needsReview, fn ($q) => $q->where('needs_review', true))
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search): void {
                $sub->where('booking_code', 'like', '%'.$search.'%')
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$search.'%'));
            }))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.bookings.index', [
            'bookings' => $bookings,
            'fields' => Field::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => BookingStatus::cases(),
            'filters' => [
                'status' => $status,
                'date' => $date ?? '',
                'field_id' => $fieldId,
                'needs_review' => $needsReview,
                'search' => $search,
            ],
        ]);
    }

    public function show(Booking $booking): View
    {
        $booking->load([
            'user',
            'field',
            'payments' => fn ($query) => $query->latest('id'),
        ]);

        $timezone = config('app.timezone', 'Asia/Jakarta');
        $canMarkCompleted = $booking->status->canTransitionTo(BookingStatus::Completed)
            && (
                $booking->booking_date === null
                || Carbon::parse($booking->booking_date->toDateString().' '.$booking->end_time, $timezone)->lte(now($timezone))
            );

        return view('admin.bookings.show', [
            'booking' => $booking,
            'canMarkCompleted' => $canMarkCompleted,
        ]);
    }

    public function updateStatus(
        UpdateAdminBookingStatusRequest $request,
        Booking $booking,
        BookingService $bookingService
    ): RedirectResponse {
        $target = BookingStatus::from((string) $request->validated('status'));

        if ($target === BookingStatus::Cancelled) {
            try {
                $bookingService->cancelBooking($booking, $request->user());
            } catch (InvalidArgumentException $exception) {
                return redirect()
                    ->route('admin.bookings.show', $booking)
                    ->with('error', $exception->getMessage());
            }
        } else {
            $timezone = config('app.timezone', 'Asia/Jakarta');
            $now = now($timezone);

            $errorMessage = DB::transaction(function () use ($booking, $target, $timezone, $now): ?string {
                $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

                if (! $locked->status->canTransitionTo($target)) {
                    return 'Status booking tidak dapat diubah karena sudah berubah sebelumnya.';
                }

                if (
                    $locked->status === BookingStatus::Paid
                    && $target === BookingStatus::Completed
                    && $locked->booking_date !== null
                ) {
                    $endAt = Carbon::parse(
                        $locked->booking_date->toDateString().' '.$locked->end_time,
                        $timezone
                    );

                    if ($endAt->gt($now)) {
                        return 'Booking belum dapat ditandai selesai sebelum waktu selesai jadwal terlewati.';
                    }
                }

                $locked->update(['status' => $target]);
                if ($target === BookingStatus::Completed) {
                    $locked->releaseSlots();
                }

                return null;
            });

            if ($errorMessage !== null) {
                return redirect()
                    ->route('admin.bookings.show', $booking)
                    ->with('error', $errorMessage);
            }
        }

        Log::info('Admin updated booking status', [
            'booking_code' => $booking->booking_code,
            'status' => $target->value,
            'admin_id' => $request->user()->id,
        ]);

        return redirect()
            ->route('admin.bookings.show', $booking)
            ->with('success', "Status booking berhasil diubah menjadi {$target->label()}.");
    }

    public function resolveReview(Request $request, Booking $booking): RedirectResponse
    {
        $booking->update(['needs_review' => false]);

        Log::info('Admin resolved booking review', [
            'booking_code' => $booking->booking_code,
            'admin_id' => $request->user()->id,
        ]);

        return redirect()
            ->route('admin.bookings.show', $booking)
            ->with('success', 'Tanda perlu review telah diselesaikan.');
    }

    private function parseValidDate(string $date): ?string
    {
        if ($date === '') {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $date);

            if ($parsed === false || $parsed->toDateString() !== $date) {
                return null;
            }

            return $parsed->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    public function walkIn(StoreWalkInBookingRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $fieldId = (int) $data['field_id'];
        $date = (string) $data['date'];
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = now($timezone);
        $today = $now->copy()->startOfDay();
        $startAt = Carbon::parse($date.' '.$data['start_time'], $timezone);
        $startTime = $startAt->format('H:i:s');
        $endTime = Carbon::parse($date.' '.$data['end_time'], $timezone)->format('H:i:s');

        $error = DB::transaction(function () use ($request, $data, $fieldId, $date, $timezone, $now, $today, $startAt, $startTime, $endTime): ?array {
            $lockedField = Field::query()->lockForUpdate()->findOrFail($fieldId);

            if (! $lockedField->is_active) {
                return ['field_id', 'Lapangan sedang tidak aktif.'];
            }

            if (Carbon::parse($date, $timezone)->lt($today)) {
                return ['date', 'Tanggal walk-in tidak boleh di masa lalu.'];
            }

            if ($startTime < $lockedField->open_time || $endTime > $lockedField->close_time) {
                return ['start_time', 'Jam yang dipilih berada di luar jam operasional lapangan.'];
            }

            if ($startAt->lte($now)) {
                return ['start_time', 'Slot waktu yang sudah lewat tidak dapat dicatat.'];
            }

            $hasBlockedOverlap = BlockedSlot::query()
                ->where('field_id', $fieldId)
                ->overlapping($date, $startTime, $endTime)
                ->exists();

            $hasBookingOverlap = Booking::query()
                ->where('field_id', $fieldId)
                ->holdingSlot()
                ->overlapping($date, $startTime, $endTime)
                ->exists();

            if ($hasBlockedOverlap || $hasBookingOverlap) {
                return ['start_time', 'Slot sudah terisi atau diblokir oleh transaksi lain.'];
            }

            BlockedSlot::query()->create([
                'field_id' => $fieldId,
                'date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'reason' => 'Walk-in: '.trim($data['customer_name']),
                'created_by' => $request->user()->id,
            ]);

            return null;
        });

        if ($error !== null) {
            return back()
                ->withErrors([$error[0] => $error[1]])
                ->withInput();
        }

        return redirect()
            ->route('admin.bookings.index')
            ->with('success', 'Slot walk-in berhasil dicatat sebagai slot terblokir.');
    }
}
