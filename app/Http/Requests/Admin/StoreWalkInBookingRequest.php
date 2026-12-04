<?php

namespace App\Http\Requests\Admin;

use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreWalkInBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'field_id' => ['required', 'integer', 'exists:fields,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i,H:i:s', 'regex:/^\d{2}:00(:00)?$/'],
            'end_time' => ['required', 'date_format:H:i,H:i:s', 'regex:/^\d{2}:00(:00)?$/', 'after:start_time'],
            'customer_name' => ['required', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'field_id.required' => 'Lapangan wajib dipilih.',
            'field_id.exists' => 'Lapangan tidak ditemukan.',
            'date.required' => 'Tanggal walk-in wajib diisi.',
            'date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'start_time.required' => 'Jam mulai wajib diisi.',
            'start_time.date_format' => 'Format jam mulai harus JJ:MM.',
            'start_time.regex' => 'Jam mulai harus menggunakan jam bulat (menit 00).',
            'end_time.required' => 'Jam selesai wajib diisi.',
            'end_time.date_format' => 'Format jam selesai harus JJ:MM.',
            'end_time.regex' => 'Jam selesai harus menggunakan jam bulat (menit 00).',
            'end_time.after' => 'Jam selesai harus lebih besar dari jam mulai.',
            'customer_name.required' => 'Nama pelanggan walk-in wajib diisi.',
            'customer_name.max' => 'Nama pelanggan maksimal 120 karakter.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $fieldId = $this->integer('field_id');
                $date = (string) $this->input('date');
                $start = (string) $this->input('start_time');
                $end = (string) $this->input('end_time');
                $timezone = config('app.timezone', 'Asia/Jakarta');
                $now = now($timezone);
                $today = $now->copy()->startOfDay();

                $field = Field::query()->find($fieldId);
                if ($field === null || ! $field->is_active) {
                    $validator->errors()->add('field_id', 'Lapangan sedang tidak aktif.');
                }

                if (Carbon::parse($date, $timezone)->lt($today)) {
                    $validator->errors()->add('date', 'Tanggal walk-in tidak boleh di masa lalu.');
                }

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $startAt = Carbon::parse($date.' '.$start, $timezone);
                $startHis = $startAt->format('H:i:s');
                $endHis = Carbon::parse($date.' '.$end, $timezone)->format('H:i:s');

                if ($startHis < $field->open_time || $endHis > $field->close_time) {
                    $validator->errors()->add('start_time', 'Jam yang dipilih berada di luar jam operasional lapangan.');

                    return;
                }

                if ($startAt->lte($now)) {
                    $validator->errors()->add('start_time', 'Slot waktu yang sudah lewat tidak dapat dicatat.');

                    return;
                }

                $hasBlockedOverlap = BlockedSlot::query()
                    ->where('field_id', $fieldId)
                    ->overlapping($date, $startHis, $endHis)
                    ->exists();

                if ($hasBlockedOverlap) {
                    $validator->errors()->add('start_time', 'Slot sudah diblokir pada rentang jam tersebut.');

                    return;
                }

                $hasBookingOverlap = Booking::query()
                    ->where('field_id', $fieldId)
                    ->holdingSlot()
                    ->overlapping($date, $startHis, $endHis)
                    ->exists();

                if ($hasBookingOverlap) {
                    $validator->errors()->add('start_time', 'Slot sedang terisi oleh booking aktif.');
                }
            },
        ];
    }
}
