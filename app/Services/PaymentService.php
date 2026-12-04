<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidSignatureException;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Field;
use App\Models\Payment;
use App\Notifications\BookingExpired;
use App\Notifications\PaymentConfirmed;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Midtrans\Config as MidtransConfig;
use Midtrans\Snap;
use Midtrans\Transaction;
use RuntimeException;
use Throwable;

class PaymentService
{
    public function createSnapToken(Booking $booking): Payment
    {
        return Cache::lock("payment-snap:{$booking->id}", 45)->block(10, function () use ($booking): Payment {
            $now = now(config('app.timezone', 'Asia/Jakarta'));
            $freshBooking = Booking::query()->with(['user', 'field'])->findOrFail($booking->id);

            if ($freshBooking->status !== BookingStatus::Pending || $freshBooking->expires_at === null || $freshBooking->expires_at->lte($now)) {
                throw new InvalidArgumentException('Booking tidak dalam status menunggu pembayaran atau sudah kedaluwarsa.');
            }

            $existingPending = $freshBooking->payments()
                ->where('status', PaymentStatus::Pending->value)
                ->whereNotNull('snap_token')
                ->latest('id')
                ->first();

            if ($existingPending !== null) {
                return $existingPending;
            }

            $remainingSeconds = $now->diffInSeconds($freshBooking->expires_at, false);

            if ($remainingSeconds < 60) {
                throw new InvalidArgumentException('Sisa waktu pembayaran kurang dari 1 menit. Silakan buat booking baru.');
            }

            $orderId = 'PAY-'.$freshBooking->booking_code.'-'.Str::upper(Str::random(4));
            $remainingMinutes = max(1, (int) floor($remainingSeconds / 60));

            $payload = [
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => $freshBooking->total_price,
                ],
                'customer_details' => [
                    'first_name' => $freshBooking->user->name,
                    'email' => $freshBooking->user->email,
                ],
                'item_details' => [
                    [
                        'id' => 'FIELD-'.$freshBooking->field_id,
                        'price' => $freshBooking->total_price,
                        'quantity' => 1,
                        'name' => Str::limit(
                            $freshBooking->field->name.' ('.substr($freshBooking->start_time, 0, 5).'-'.substr($freshBooking->end_time, 0, 5).')',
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
                    'booking_code' => $freshBooking->booking_code,
                    'order_id' => $orderId,
                    'error' => $exception->getMessage(),
                ]);

                throw new RuntimeException('Gagal membuat sesi pembayaran Midtrans. Silakan coba lagi.', 0, $exception);
            }

            if (empty($response['token'])) {
                Log::warning('Midtrans Snap token creation failed: empty token', [
                    'booking_code' => $freshBooking->booking_code,
                    'order_id' => $orderId,
                ]);

                throw new RuntimeException('Gagal membuat sesi pembayaran Midtrans. Silakan coba lagi.');
            }

            try {
                $payment = DB::transaction(function () use ($freshBooking, $orderId, $response): Payment {
                    $lockedBooking = Booking::query()->lockForUpdate()->findOrFail($freshBooking->id);
                    $txNow = now(config('app.timezone', 'Asia/Jakarta'));

                    if ($lockedBooking->status !== BookingStatus::Pending || $lockedBooking->expires_at === null || $lockedBooking->expires_at->lte($txNow)) {
                        throw new InvalidArgumentException('Booking tidak dalam status menunggu pembayaran atau sudah kedaluwarsa.');
                    }

                    return Payment::query()->create([
                        'booking_id' => $lockedBooking->id,
                        'order_id' => $orderId,
                        'snap_token' => (string) $response['token'],
                        'gross_amount' => $lockedBooking->total_price,
                        'status' => PaymentStatus::Pending,
                        'raw_response' => $response,
                    ]);
                });
            } catch (Throwable $exception) {
                $this->expireOrCancelRemoteTransactions([$orderId], 'cancel');

                throw $exception;
            }

            Log::info('Midtrans Snap token created', [
                'booking_code' => $freshBooking->booking_code,
                'order_id' => $orderId,
            ]);

            return $payment;
        });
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

        $signatureSecret = (string) config('midtrans.server_key');
        $expectedSignature = hash('sha512', $orderId.$statusCode.$grossAmount.$signatureSecret);

        if ($signatureSecret === '' || $signatureKey === '' || ! hash_equals($expectedSignature, $signatureKey)) {
            Log::warning('Midtrans webhook rejected: invalid signature', ['order_id' => $orderId]);

            throw new InvalidSignatureException('Signature webhook tidak valid.');
        }

        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $targetStatus = $this->mapMidtransStatus(
            $transactionStatus,
            (string) ($payload['fraud_status'] ?? '')
        );

        $fieldId = Payment::query()
            ->join('bookings', 'bookings.id', '=', 'payments.booking_id')
            ->where('payments.order_id', $orderId)
            ->value('bookings.field_id');

        return DB::transaction(function () use ($orderId, $grossAmount, $payload, $transactionStatus, $targetStatus, $fieldId): Payment {
            if ($fieldId !== null) {
                Field::query()->lockForUpdate()->find($fieldId);
            }

            $payment = Payment::query()->where('order_id', $orderId)->lockForUpdate()->first();

            if ($payment === null) {
                Log::warning('Midtrans webhook ignored: payment not found', ['order_id' => $orderId]);

                throw (new ModelNotFoundException)->setModel(Payment::class, [$orderId]);
            }

            $booking = Booking::query()->lockForUpdate()->findOrFail($payment->booking_id);

            if (! is_numeric($grossAmount) || (int) round((float) $grossAmount) !== $payment->gross_amount) {
                Log::error('Midtrans webhook rejected: gross_amount mismatch', [
                    'order_id' => $orderId,
                    'booking_code' => $booking->booking_code,
                    'expected_amount' => $payment->gross_amount,
                    'received_amount' => $grossAmount,
                ]);

                $booking->update(['needs_review' => true]);

                return $payment;
            }

            if ($targetStatus === null) {
                if (in_array($transactionStatus, ['partial_refund', 'chargeback'], true)) {
                    $booking->update(['needs_review' => true]);
                    $payment->update(['raw_response' => $payload]);

                    Log::warning('Midtrans webhook requires manual review', [
                        'order_id' => $orderId,
                        'booking_code' => $booking->booking_code,
                        'transaction_status' => $transactionStatus,
                    ]);

                    return $payment->fresh('booking');
                }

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

            // Allow late settlement webhook to be recorded and flagged if booking is no longer pending.
            $isLateSettlementOnNonPendingBooking = $targetStatus === PaymentStatus::Settlement
                && in_array($payment->status, [PaymentStatus::Expired, PaymentStatus::Failed], true)
                && in_array($booking->status, [
                    BookingStatus::Expired,
                    BookingStatus::Cancelled,
                    BookingStatus::Paid,
                    BookingStatus::Completed,
                ], true);

            if (! $isLateSettlementOnNonPendingBooking && ! $payment->status->canTransitionTo($targetStatus)) {
                Log::warning('Midtrans webhook rejected: invalid status transition', [
                    'order_id' => $orderId,
                    'from' => $payment->status->value,
                    'to' => $targetStatus->value,
                ]);

                return $payment;
            }

            $previousStatus = $payment->status->value;
            $timezone = config('app.timezone', 'Asia/Jakarta');
            $now = now($timezone);

            $payment->update([
                'status' => $targetStatus,
                'payment_type' => isset($payload['payment_type']) ? (string) $payload['payment_type'] : $payment->payment_type,
                'paid_at' => $targetStatus === PaymentStatus::Settlement ? $now : $payment->paid_at,
                'raw_response' => $payload,
            ]);

            if ($targetStatus === PaymentStatus::Settlement) {
                if ($booking->status === BookingStatus::Pending) {
                    $isExpiredUnusable = $booking->expires_at !== null
                        && $booking->expires_at->lte($now)
                        && (
                            (
                                $booking->booking_date !== null
                                && Carbon::parse($booking->booking_date->toDateString().' '.$booking->start_time, $timezone)->lte($now)
                            )
                            || Booking::query()
                                ->where('field_id', $booking->field_id)
                                ->whereKeyNot($booking->id)
                                ->holdingSlot($now)
                                ->overlapping($booking->booking_date, $booking->start_time, $booking->end_time)
                                ->exists()
                            || BlockedSlot::query()
                                ->where('field_id', $booking->field_id)
                                ->overlapping($booking->booking_date, $booking->start_time, $booking->end_time)
                                ->exists()
                        );

                    if ($isExpiredUnusable) {
                        $booking->update([
                            'status' => BookingStatus::Expired,
                            'needs_review' => true,
                        ]);
                        $booking->releaseSlots();

                        Log::warning('Late settlement conflict or past schedule on expired pending booking', [
                            'booking_code' => $booking->booking_code,
                            'order_id' => $orderId,
                            'gross_amount' => $payment->gross_amount,
                        ]);
                    } else {
                        $booking->update([
                            'status' => BookingStatus::Paid,
                            'expires_at' => null,
                        ]);

                        if ($booking->slots()->doesntExist() && $booking->booking_date !== null) {
                            BookingSlot::query()
                                ->where('field_id', $booking->field_id)
                                ->where('booking_date', $booking->booking_date->toDateString())
                                ->whereHas('booking', fn ($query) => $query->expiredPending($now))
                                ->delete();

                            $booking->reserveSlots();
                        }

                        $booking->loadMissing(['user', 'field']);
                        $booking->user->notify(new PaymentConfirmed($booking));
                    }
                } elseif (in_array($booking->status, [BookingStatus::Expired, BookingStatus::Cancelled], true)) {
                    $booking->update(['needs_review' => true]);

                    Log::warning('Late settlement received for expired or cancelled booking', [
                        'booking_code' => $booking->booking_code,
                        'booking_status' => $booking->status->value,
                        'previous_payment_status' => $previousStatus,
                        'order_id' => $orderId,
                        'gross_amount' => $payment->gross_amount,
                    ]);
                } elseif (in_array($booking->status, [BookingStatus::Paid, BookingStatus::Completed], true)) {
                    $booking->update(['needs_review' => true]);

                    Log::warning('Additional settlement received for already paid or completed booking', [
                        'booking_code' => $booking->booking_code,
                        'booking_status' => $booking->status->value,
                        'previous_payment_status' => $previousStatus,
                        'order_id' => $orderId,
                        'gross_amount' => $payment->gross_amount,
                    ]);
                }
            } elseif ($targetStatus === PaymentStatus::Expired && $booking->status === BookingStatus::Pending) {
                $booking->update(['status' => BookingStatus::Expired]);
                $booking->releaseSlots();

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
     * @param  list<string>  $orderIds
     */
    public function expireOrCancelRemoteTransactions(array $orderIds, string $action = 'cancel'): void
    {
        if ($orderIds === [] || ! $this->configureMidtrans()) {
            return;
        }

        foreach ($orderIds as $orderId) {
            try {
                $this->requestMidtransTransactionAction($orderId, $action);
                Log::info("Midtrans remote {$action} sent", ['order_id' => $orderId]);
            } catch (Throwable $exception) {
                Log::warning("Midtrans remote {$action} failed", [
                    'order_id' => $orderId,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{token: string, redirect_url: string|null}
     */
    protected function requestSnapTransaction(array $payload): array
    {
        if (! $this->configureMidtrans()) {
            throw new RuntimeException('Konfigurasi Midtrans server key belum diisi.');
        }

        $result = Snap::createTransaction($payload);

        return [
            'token' => (string) ($result->token ?? ''),
            'redirect_url' => isset($result->redirect_url) ? (string) $result->redirect_url : null,
        ];
    }

    protected function requestMidtransTransactionAction(string $orderId, string $action): void
    {
        if ($action === 'expire') {
            Transaction::expire($orderId);

            return;
        }

        Transaction::cancel($orderId);
    }

    private function configureMidtrans(): bool
    {
        $serverKey = (string) config('midtrans.server_key');
        if ($serverKey === '') {
            return false;
        }

        MidtransConfig::$serverKey = $serverKey;
        MidtransConfig::$isProduction = (bool) config('midtrans.is_production', false);
        MidtransConfig::$isSanitized = (bool) config('midtrans.is_sanitized', true);
        MidtransConfig::$is3ds = (bool) config('midtrans.is_3ds', true);
        MidtransConfig::$curlOptions = [
            CURLOPT_HTTPHEADER => [],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
        ];

        return true;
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
            'refund' => PaymentStatus::Refunded,
            default => null,
        };
    }
}
