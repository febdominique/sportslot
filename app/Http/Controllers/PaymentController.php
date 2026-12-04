<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class PaymentController extends Controller
{
    public function show(Booking $booking, PaymentService $paymentService): View|RedirectResponse
    {
        $booking->load(['field', 'latestPayment']);

        try {
            $payment = $paymentService->createSnapToken($booking);
        } catch (Throwable $exception) {
            return redirect()
                ->route('bookings.show', $booking)
                ->with('error', $exception->getMessage());
        }

        return view('payments.show', [
            'booking' => $booking,
            'payment' => $payment,
        ]);
    }

    public function pay(Request $request, Booking $booking, PaymentService $paymentService): JsonResponse|RedirectResponse
    {
        try {
            $payment = $paymentService->createSnapToken($booking);
        } catch (Throwable $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->with('error', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'snap_token' => $payment->snap_token,
                'order_id' => $payment->order_id,
            ]);
        }

        return redirect()
            ->route('bookings.pay.show', $booking)
            ->with('snap_token', $payment->snap_token);
    }

    public function finish(Request $request): View
    {
        return $this->renderResult($request, 'finish');
    }

    public function unfinish(Request $request): View
    {
        return $this->renderResult($request, 'unfinish');
    }

    public function error(Request $request): View
    {
        return $this->renderResult($request, 'error');
    }

    private function renderResult(Request $request, string $state): View
    {
        $orderId = trim((string) $request->query('order_id', ''));
        $authorizedPayment = null;

        if ($orderId !== '') {
            $payment = Payment::query()
                ->with(['booking.field'])
                ->where('order_id', $orderId)
                ->first();

            if ($payment !== null && ($request->user()->isAdmin() || $payment->booking->user_id === $request->user()->id)) {
                $authorizedPayment = $payment;
            }
        }

        return view('payments.result', [
            'state' => $state,
            'payment' => $authorizedPayment,
            'booking' => $authorizedPayment?->booking,
        ]);
    }
}
