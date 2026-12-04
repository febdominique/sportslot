<?php

namespace App\Services;

use App\Models\Booking;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class InvoiceService
{
    public function invoiceNumber(Booking $booking): string
    {
        return 'INV-'.$booking->booking_code;
    }

    public function download(Booking $booking): Response
    {
        $booking->loadMissing(['user', 'field', 'latestPayment']);

        $pdf = Pdf::loadView('pdf.invoice', [
            'booking' => $booking,
            'invoiceNumber' => $this->invoiceNumber($booking),
        ])->setPaper('a4');

        return $pdf->download("invoice-{$booking->booking_code}.pdf");
    }
}
