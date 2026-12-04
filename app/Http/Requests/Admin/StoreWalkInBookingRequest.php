<?php

namespace App\Http\Requests\Admin;

use App\Models\BlockedSlot;
use App\Models\Booking;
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
            'start_time' => ['required', 'date_format:H:i,H:i:s'],
            'end_time' => ['required', 'date_format:H:i,H:i:s', 'after:start_time'],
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
            'end_time.required' => 'Jam selesai wajib diisi.',
            'end_time.date_format' => 'Format jam selesai harus JJ:MM.',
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

                $hasBlockedOverlap = BlockedSlot::query()
                    ->where('field_id', $fieldId)
                    ->overlapping($date, $start, $end)
                    ->exists();

                if ($hasBlockedOverlap) {
                    $validator->errors()->add('start_time', 'Slot sudah diblokir pada rentang jam tersebut.');

                    return;
                }

                $hasBookingOverlap = Booking::query()
                    ->where('field_id', $fieldId)
                    ->holdingSlot()
                    ->overlapping($date, $start, $end)
                    ->exists();

                if ($hasBookingOverlap) {
                    $validator->errors()->add('start_time', 'Slot sedang terisi oleh booking aktif.');
                }
            },
        ];
    }
}
