<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingReminder extends Notification implements ShouldQueue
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
            ->subject('Pengingat Jadwal Main — '.$booking->booking_code)
            ->greeting('Halo, '.$notifiable->name.'!')
            ->line('Jadwal main Anda akan dimulai dalam kurang dari 2 jam.')
            ->line('Kode Booking: '.$booking->booking_code)
            ->line('Lapangan: '.$booking->field->name)
            ->line('Waktu: '.$booking->booking_date->format('d M Y').' ('.substr($booking->start_time, 0, 5).'–'.substr($booking->end_time, 0, 5).' WIB)')
            ->action('Lihat Detail Booking', route('bookings.show', $booking))
            ->line('Harap datang 10 menit sebelum jadwal dimulai.');
    }
}
