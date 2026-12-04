<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingExpired extends Notification implements ShouldQueue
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
            ->subject('Booking Kedaluwarsa — '.$booking->booking_code)
            ->greeting('Halo, '.$notifiable->name)
            ->line('Booking Anda telah kedaluwarsa karena melewati batas waktu pembayaran 15 menit.')
            ->line('Kode Booking: '.$booking->booking_code)
            ->line('Lapangan: '.$booking->field->name)
            ->line('Jadwal: '.$booking->booking_date->format('d M Y').' ('.substr($booking->start_time, 0, 5).'–'.substr($booking->end_time, 0, 5).' WIB)')
            ->action('Cari Jadwal Lain', route('fields.index'))
            ->line('Slot telah dilepas kembali agar dapat dipesan.');
    }
}
