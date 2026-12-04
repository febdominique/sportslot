<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidSignatureException;
use App\Models\Booking;
use App\Models\Payment;
use App\Notifications\BookingExpired;
use App\Notifications\PaymentConfirmed;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Midtrans\Config as MidtransConfig;
use Midtrans\Snap;
use RuntimeException;
use Throwable;

class PaymentService
{
    public function createSnapToken(Booking $booking): Payment
    {
        $now = now(config('app.timezone', 'Asia/Jakarta'));

        if ($booking->status !== BookingStatus::Pending || $booking->expires_at === null || $booking->expires_at->lte($now)) {
            throw new InvalidArgumentException('Booking tidak dalam status menunggu pembayaran atau sudah kedaluwarsa.');
        }

        $existingPending = $booking->payments()
            ->where('status', PaymentStatus::Pending->value)
            ->whereNotNull('snap_token')
            ->latest('id')
            ->first();

        if ($existingPending !== null) {
            return $existingPending;
        }

        $booking->loadMissing(['user', 'field']);

        $orderId = 'PAY-'.$booking->booking_code.'-'.Str::upper(Str::random(4));
        $remainingMinutes = max(1, (int) ceil($now->diffInSeconds($booking->expires_at, false) / 60));

        $payload = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $booking->total_price,
            ],
            'customer_details' => [
                'first_name' => $booking->user->name,
                'email' => $booking->user->email,
            ],
            'item_details' => [
                [
                    'id' => 'FIELD-'.$booking->field_id,
                    'price' => $booking->total_price,
                    'quantity' => 1,
                    'name' => Str::limit(
                        $booking->field->name.' ('.substr($booking->start_time, 0, 5).'-'.substr($booking->end_time, 0, 5).')',
                        50,
                        ''
                    ),
                ],
            ],
            'expiry' => [
                'start_time' => $now->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => $remainingMinutes,
            ],
            'callbacks' => [
                'finish' => route('payments.finish'),
                'unfinish' => route('payments.unfinish'),
                'error' => route('payments.error'),
            ],
        ];

        try {
            $response = $this->requestSnapTransaction($payload);
        } catch (Throwable $exception) {
            Log::warning('Midtrans Snap token creation failed', [
                'booking_code' => $booking->booking_code,
                'order_id' => $orderId,
                'error' => $exception->getMessage(),
            ]);

            throw new RuntimeException('Gagal membuat sesi pembayaran Midtrans. Silakan coba lagi.', 0, $exception);
        }

        if (empty($response['token'])) {
            Log::warning('Midtrans Snap token creation failed: empty token', [
                'booking_code' => $booking->booking_code,
                'order_id' => $orderId,
            ]);

            throw new RuntimeException('Gagal membuat sesi pembayaran Midtrans. Silakan coba lagi.');
        }

        $payment = Payment::query()->create([
            'booking_id' => $booking->id,
            'order_id' => $orderId,
            'snap_token' => (string) $response['token'],
            'gross_amount' => $booking->total_price,
            'status' => PaymentStatus::Pending,
            'raw_response' => $response,
        ]);

        Log::info('Midtrans Snap token created', [
            'booking_code' => $booking->booking_code,
            'order_id' => $orderId,
        ]);

        return $payment;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleNotification(array $payload): Payment
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');

        Log::info('Midtrans webhook received', [
            'order_id' => $orderId,
            'transaction_status' => $payload['transaction_status'] ?? null,
            'status_code' => $statusCode,
            'payment_type' => $payload['payment_type'] ?? null,
        ]);

        $signatureSecret = (string) (config('midtrans.signature_key') ?: config('midtrans.server_key'));
        $expectedSignature = hash('sha512', $orderId.$statusCode.$grossAmount.$signatureSecret);

        if ($signatureSecret === '' || $signatureKey === '' || ! hash_equals($expectedSignature, $signatureKey)) {
            Log::warning('Midtrans webhook rejected: invalid signature', ['order_id' => $orderId]);

            throw new InvalidSignatureException('Signature webhook tidak valid.');
        }

        $targetStatus = $this->mapMidtransStatus(
            (string) ($payload['transaction_status'] ?? ''),
            (string) ($payload['fraud_status'] ?? '')
        );

        return DB::transaction(function () use ($orderId, $payload, $targetStatus): Payment {
            $payment = Payment::query()->where('order_id', $orderId)->lockForUpdate()->first();

            if ($payment === null) {
                Log::warning('Midtrans webhook ignored: payment not found', ['order_id' => $orderId]);

                throw (new ModelNotFoundException)->setModel(Payment::class, [$orderId]);
            }

            $booking = Booking::query()->lockForUpdate()->findOrFail($payment->booking_id);

            if ($targetStatus === null) {
                Log::warning('Midtrans webhook ignored: unmapped status', [
                    'order_id' => $orderId,
                    'transaction_status' => $payload['transaction_status'] ?? null,
                ]);

                return $payment;
            }

            if ($payment->status === $targetStatus) {
                if ($targetStatus === PaymentStatus::Pending) {
                    $payment->update([
                        'payment_type' => isset($payload['payment_type']) ? (string) $payload['payment_type'] : $payment->payment_type,
                        'raw_response' => $payload,
                    ]);

                    Log::info('Midtrans webhook pending updated', [
                        'order_id' => $orderId,
                        'payment_type' => $payload['payment_type'] ?? null,
                    ]);

                    return $payment->fresh('booking');
                }

                Log::info('Midtrans webhook duplicate ignored', [
                    'order_id' => $orderId,
                    'status' => $targetStatus->value,
                ]);

                return $payment;
            }

            // Allow late settlement webhook to be recorded and flagged even if ExpirePendingBookings already marked payment expired.
            $isLateSettlementOnExpiredBooking = $targetStatus === PaymentStatus::Settlement
                && $payment->status === PaymentStatus::Expired
                && in_array($booking->status, [BookingStatus::Expired, BookingStatus::Cancelled], true);

            if (! $isLateSettlementOnExpiredBooking && ! $payment->status->canTransitionTo($targetStatus)) {
                Log::warning('Midtrans webhook rejected: invalid status transition', [
                    'order_id' => $orderId,
                    'from' => $payment->status->value,
                    'to' => $targetStatus->value,
                ]);

                return $payment;
            }

            $previousStatus = $payment->status->value;
            $now = now(config('app.timezone', 'Asia/Jakarta'));

            $payment->update([
                'status' => $targetStatus,
                'payment_type' => isset($payload['payment_type']) ? (string) $payload['payment_type'] : $payment->payment_type,
                'paid_at' => $targetStatus === PaymentStatus::Settlement ? $now : $payment->paid_at,
                'raw_response' => $payload,
            ]);

            if ($targetStatus === PaymentStatus::Settlement) {
                if ($booking->status === BookingStatus::Pending) {
                    $booking->update([
                        'status' => BookingStatus::Paid,
                        'expires_at' => null,
                    ]);

                    $booking->loadMissing(['user', 'field']);
                    $booking->user->notify(new PaymentConfirmed($booking));
                } elseif (in_array($booking->status, [BookingStatus::Expired, BookingStatus::Cancelled], true)) {
                    $booking->update(['needs_review' => true]);

                    Log::warning('Late settlement received for expired or cancelled booking', [
                        'booking_code' => $booking->booking_code,
                        'booking_status' => $booking->status->value,
                        'previous_payment_status' => $previousStatus,
                        'order_id' => $orderId,
                        'gross_amount' => $payment->gross_amount,
                    ]);
                }
            } elseif ($targetStatus === PaymentStatus::Expired && $booking->status === BookingStatus::Pending) {
                $booking->update(['status' => BookingStatus::Expired]);

                $booking->loadMissing(['user', 'field']);
                $booking->user->notify(new BookingExpired($booking));
            }

            Log::info('Midtrans webhook processed', [
                'order_id' => $orderId,
                'from_status' => $previousStatus,
                'payment_status' => $targetStatus->value,
                'booking_code' => $booking->booking_code,
                'booking_status' => $booking->status->value,
            ]);

            return $payment->fresh('booking');
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{token: string, redirect_url: string|null}
     */
    protected function requestSnapTransaction(array $payload): array
    {
        $serverKey = (string) config('midtrans.server_key');
        if ($serverKey === '') {
            throw new RuntimeException('Konfigurasi Midtrans server key belum diisi.');
        }

        MidtransConfig::$serverKey = $serverKey;
        MidtransConfig::$isProduction = (bool) config('midtrans.is_production', false);
        MidtransConfig::$isSanitized = (bool) config('midtrans.is_sanitized', true);
        MidtransConfig::$is3ds = (bool) config('midtrans.is_3ds', true);

        $result = Snap::createTransaction($payload);

        return [
            'token' => (string) ($result->token ?? ''),
            'redirect_url' => isset($result->redirect_url) ? (string) $result->redirect_url : null,
        ];
    }

    private function mapMidtransStatus(string $transactionStatus, string $fraudStatus): ?PaymentStatus
    {
        return match ($transactionStatus) {
            'settlement' => PaymentStatus::Settlement,
            'capture' => match ($fraudStatus) {
                'accept', '' => PaymentStatus::Settlement,
                'challenge' => PaymentStatus::Pending,
                default => PaymentStatus::Failed,
            },
            'pending' => PaymentStatus::Pending,
            'deny', 'cancel' => PaymentStatus::Failed,
            'expire' => PaymentStatus::Expired,
            default => null,
        };
    }
}
