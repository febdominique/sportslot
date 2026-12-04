<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class PaymentController extends Controller
{
    public function show(Request $request, Booking $booking, PaymentService $paymentService): View|RedirectResponse
    {
        $booking->load(['field', 'latestPayment']);

        try {
            $payment = $paymentService->createSnapToken($booking);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return redirect()
                ->route('bookings.show', $booking)
                ->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            $this->logUnexpectedPaymentError($request, $booking, $exception);

            return redirect()
                ->route('bookings.show', $booking)
                ->with('error', 'Terjadi kesalahan saat memproses pembayaran. Silakan coba lagi.');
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
        } catch (InvalidArgumentException $exception) {
            return $this->paymentErrorResponse($request, $exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            return $this->paymentErrorResponse($request, $exception->getMessage(), 502);
        } catch (Throwable $exception) {
            $this->logUnexpectedPaymentError($request, $booking, $exception);

            return $this->paymentErrorResponse(
                $request,
                'Terjadi kesalahan saat memproses pembayaran. Silakan coba lagi.',
                500
            );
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

    private function paymentErrorResponse(Request $request, string $message, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        return back()->with('error', $message);
    }

    private function logUnexpectedPaymentError(Request $request, Booking $booking, Throwable $exception): void
    {
        Log::error('Unexpected payment error', [
            'booking_code' => $booking->booking_code,
            'user_id' => $request->user()?->id,
            'exception' => $exception::class,
            'error' => $exception->getMessage(),
        ]);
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
