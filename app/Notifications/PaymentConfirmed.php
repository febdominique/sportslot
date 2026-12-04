<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentConfirmed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Booking $booking,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking->loadMissing('field');

        return (new MailMessage)
            ->subject('Pembayaran Dikonfirmasi — '.$booking->booking_code)
            ->markdown('mail.bookings.payment-confirmed', [
                'customerName' => $notifiable->name,
                'booking' => $booking,
                'dateLabel' => $booking->booking_date->locale('id')->translatedFormat('d F Y'),
                'timeRange' => substr($booking->start_time, 0, 5).'–'.substr($booking->end_time, 0, 5).' WIB',
                'formattedTotal' => 'Rp '.number_format($booking->total_price, 0, ',', '.'),
                'detailUrl' => route('bookings.show', $booking),
            ]);
    }
}
