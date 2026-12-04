<?php

namespace App\Http\Requests\Admin;

use App\Models\BlockedSlot;
use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreBlockedSlotRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'field_id.required' => 'Lapangan wajib dipilih.',
            'field_id.exists' => 'Lapangan yang dipilih tidak ditemukan.',
            'date.required' => 'Tanggal blokir wajib diisi.',
            'date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'start_time.required' => 'Jam mulai wajib diisi.',
            'start_time.date_format' => 'Format jam mulai harus JJ:MM.',
            'start_time.regex' => 'Jam mulai harus menggunakan jam bulat (menit 00).',
            'end_time.required' => 'Jam selesai wajib diisi.',
            'end_time.date_format' => 'Format jam selesai harus JJ:MM.',
            'end_time.regex' => 'Jam selesai harus menggunakan jam bulat (menit 00).',
            'end_time.after' => 'Jam selesai harus lebih besar dari jam mulai.',
            'reason.required' => 'Alasan pemblokiran wajib diisi.',
            'reason.max' => 'Alasan pemblokiran maksimal 255 karakter.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var BlockedSlot|null $currentBlockedSlot */
                $currentBlockedSlot = $this->route('blocked_slot');

                $hasOverlap = BlockedSlot::query()
                    ->where('field_id', $this->integer('field_id'))
                    ->overlapping(
                        (string) $this->input('date'),
                        (string) $this->input('start_time'),
                        (string) $this->input('end_time'),
                    )
                    ->when($currentBlockedSlot, fn ($query) => $query->whereKeyNot($currentBlockedSlot->id))
                    ->exists();

                if ($hasOverlap) {
                    $validator->errors()->add(
                        'start_time',
                        'Rentang jam tersebut bertumpang tindih dengan slot blokir yang sudah ada.'
                    );

                    return;
                }

                $hasBookingOverlap = Booking::query()
                    ->where('field_id', $this->integer('field_id'))
                    ->holdingSlot()
                    ->overlapping(
                        (string) $this->input('date'),
                        (string) $this->input('start_time'),
                        (string) $this->input('end_time'),
                    )
                    ->exists();

                if ($hasBookingOverlap) {
                    $validator->errors()->add(
                        'start_time',
                        'Slot sedang terisi oleh booking aktif. Batalkan booking terlebih dahulu sebelum memblokir slot.'
                    );
                }
            },
        ];
    }
}
