<?php

namespace App\Http\Controllers;

use App\Exceptions\SlotNotAvailableException;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use InvalidArgumentException;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $bookings = $request->user()
            ->bookings()
            ->with(['field', 'latestPayment'])
            ->latest('id')
            ->paginate(10);

        return view('bookings.index', [
            'bookings' => $bookings,
        ]);
    }

    public function store(StoreBookingRequest $request, BookingService $bookingService): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        [$startTime, $endTime] = $request->timeRange();

        try {
            $booking = $bookingService->create(
                $request->user(),
                (int) $data['field_id'],
                $data['booking_date'],
                $startTime,
                $endTime,
                $data['notes'] ?? null,
            );
        } catch (SlotNotAvailableException $exception) {
            return $exception->render($request);
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('success', 'Booking berhasil dibuat. Segera selesaikan pembayaran dalam 15 menit.');
    }

    public function show(Booking $booking): View
    {
        $booking->load(['field', 'latestPayment']);

        return view('bookings.show', [
            'booking' => $booking,
        ]);
    }

    public function cancel(Request $request, Booking $booking, BookingService $bookingService): RedirectResponse
    {
        try {
            $bookingService->cancelBooking($booking, $request->user());
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('success', 'Booking berhasil dibatalkan.');
    }

    public function invoice(Booking $booking, InvoiceService $invoiceService): Response
    {
        return $invoiceService->download($booking);
    }
}
