<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'field_id' => ['required', 'integer', 'exists:fields,id'],
            'booking_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i,H:i:s'],
            'end_time' => ['required', 'date_format:H:i,H:i:s', 'after:start_time'],
            'notes' => ['nullable', 'string', 'max:500'],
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
            'booking_date.required' => 'Tanggal booking wajib diisi.',
            'booking_date.date_format' => 'Format tanggal booking tidak valid.',
            'start_time.required' => 'Jam mulai wajib dipilih.',
            'start_time.date_format' => 'Format jam mulai harus JJ:MM.',
            'end_time.required' => 'Jam selesai wajib dipilih.',
            'end_time.date_format' => 'Format jam selesai harus JJ:MM.',
            'end_time.after' => 'Jam selesai harus lebih besar dari jam mulai.',
            'notes.max' => 'Catatan maksimal 500 karakter.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $timezone = config('app.timezone', 'Asia/Jakarta');
                $date = (string) $this->input('booking_date');
                $startAt = Carbon::parse($date.' '.(string) $this->input('start_time'), $timezone);
                $endAt = Carbon::parse($date.' '.(string) $this->input('end_time'), $timezone);

                if ($startAt->minute !== 0 || $startAt->second !== 0 || $endAt->minute !== 0 || $endAt->second !== 0) {
                    $validator->errors()->add('start_time', 'Slot booking harus menggunakan jam bulat.');

                    return;
                }

                $hours = $startAt->diffInHours($endAt);
                if ($hours < 1 || $hours > 3) {
                    $validator->errors()->add('end_time', 'Durasi booking minimal 1 jam dan maksimal 3 jam berurutan.');

                    return;
                }

                if ($startAt->lte(now($timezone))) {
                    $validator->errors()->add('start_time', 'Slot waktu yang sudah lewat tidak dapat dipesan.');
                }
            },
        ];
    }
}
