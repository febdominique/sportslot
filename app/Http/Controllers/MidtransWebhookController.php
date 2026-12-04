<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidSignatureException;
use App\Services\PaymentService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentService $paymentService): JsonResponse
    {
        try {
            $paymentService->handleNotification($request->all());
        } catch (InvalidSignatureException $exception) {
            throw $exception;
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Pembayaran tidak ditemukan.'], 404);
        } catch (Throwable $exception) {
            Log::error('Midtrans webhook processing failed', [
                'order_id' => $request->input('order_id'),
                'exception' => $exception::class,
                'error' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'Gagal memproses notifikasi pembayaran.'], 500);
        }

        return response()->json(['status' => 'ok']);
    }
}
