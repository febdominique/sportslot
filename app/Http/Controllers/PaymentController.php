<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class PaymentController extends Controller
{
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
            ->route('bookings.show', $booking)
            ->with('snap_token', $payment->snap_token);
    }
}
