<x-customer-layout title="Detail Booking">
    <x-slot name="header">
        <h1 class="text-xl font-bold text-slate-900">Detail Booking {{ $booking->booking_code }}</h1>
    </x-slot>

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-2 text-sm">
        <p><span class="font-medium text-slate-700">Kode:</span> {{ $booking->booking_code }}</p>
        <p><span class="font-medium text-slate-700">Lapangan:</span> {{ $booking->field->name }}</p>
        <p><span class="font-medium text-slate-700">Status:</span> {{ $booking->status->label() }}</p>
    </div>
</x-customer-layout>
