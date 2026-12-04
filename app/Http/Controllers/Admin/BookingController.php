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
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $date = (string) $request->query('date', '');
        $fieldId = (string) $request->query('field_id', '');
        $needsReview = $request->boolean('needs_review');
        $search = trim((string) $request->query('search', ''));

        $bookings = Booking::query()
            ->with(['user', 'field', 'latestPayment'])
            ->when(in_array($status, BookingStatus::values(), true), fn ($q) => $q->where('status', $status))
            ->when($date !== '', fn ($q) => $q->where('booking_date', $date))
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
                'date' => $date,
                'field_id' => $fieldId,
                'needs_review' => $needsReview,
                'search' => $search,
            ],
        ]);
    }

    public function show(Booking $booking): View
    {
        $booking->load(['user', 'field', 'payments']);

        return view('admin.bookings.show', [
            'booking' => $booking,
        ]);
    }

    public function updateStatus(
        UpdateAdminBookingStatusRequest $request,
        Booking $booking,
        BookingService $bookingService
    ): RedirectResponse {
        $target = BookingStatus::from((string) $request->validated('status'));

        if ($target === BookingStatus::Cancelled) {
            $bookingService->cancelBooking($booking, $request->user());
        } else {
            DB::transaction(function () use ($booking, $target): void {
                $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

                if ($locked->status->canTransitionTo($target)) {
                    $locked->update(['status' => $target]);
                }
            });
        }

        return redirect()
            ->route('admin.bookings.show', $booking)
            ->with('success', "Status booking berhasil diubah menjadi {$target->label()}.");
    }

    public function resolveReview(Booking $booking): RedirectResponse
    {
        $booking->update(['needs_review' => false]);

        return redirect()
            ->route('admin.bookings.show', $booking)
            ->with('success', 'Tanda perlu review telah diselesaikan.');
    }

    public function walkIn(StoreWalkInBookingRequest $request): RedirectResponse
    {
        $data = $request->validated();

        BlockedSlot::query()->create([
            'field_id' => (int) $data['field_id'],
            'date' => $data['date'],
            'start_time' => Carbon::parse($data['start_time'])->format('H:i:s'),
            'end_time' => Carbon::parse($data['end_time'])->format('H:i:s'),
            'reason' => 'Walk-in: '.trim($data['customer_name']),
            'created_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('admin.bookings.index')
            ->with('success', 'Slot walk-in berhasil dicatat sebagai slot terblokir.');
    }
}
