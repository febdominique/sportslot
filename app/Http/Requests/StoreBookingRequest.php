<?php

namespace App\Http\Requests;

use App\Models\Field;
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
            'slots' => ['nullable', 'array', 'min:1', 'max:3'],
            'slots.*' => ['required_with:slots', 'date_format:H:i,H:i:s'],
            'start_time' => ['required_without:slots', 'date_format:H:i,H:i:s'],
            'end_time' => ['required_without:slots', 'date_format:H:i,H:i:s', 'after:start_time'],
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
            'slots.array' => 'Format daftar slot tidak valid.',
            'slots.min' => 'Pilih minimal 1 slot jam.',
            'slots.max' => 'Durasi booking maksimal 3 slot (3 jam) berurutan.',
            'slots.*.date_format' => 'Format jam slot harus JJ:MM.',
            'start_time.required_without' => 'Jam mulai wajib dipilih.',
            'start_time.date_format' => 'Format jam mulai harus JJ:MM.',
            'end_time.required_without' => 'Jam selesai wajib dipilih.',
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
                $now = now($timezone);
                $date = (string) $this->input('booking_date');

                if (Carbon::parse($date, $timezone)->lt($now->copy()->startOfDay())) {
                    $validator->errors()->add('booking_date', 'Tanggal booking tidak boleh di masa lalu.');

                    return;
                }

                [$startAt, $endAt] = $this->parseRequestedRange($validator, $date, $timezone);
                if ($startAt === null || $endAt === null) {
                    return;
                }

                if ($startAt->lte($now)) {
                    $validator->errors()->add('start_time', 'Slot waktu yang sudah lewat tidak dapat dipesan.');

                    return;
                }

                $field = Field::query()->find($this->integer('field_id'));
                if ($field === null || ! $field->is_active) {
                    $validator->errors()->add('field_id', 'Lapangan sedang tidak aktif.');

                    return;
                }

                $startHis = $startAt->format('H:i:s');
                $endHis = $endAt->format('H:i:s');

                if (! $endAt->isSameDay($startAt) || $startHis < $field->open_time || $endHis > $field->close_time) {
                    $validator->errors()->add('start_time', 'Jam yang dipilih berada di luar jam operasional lapangan.');
                }
            },
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function timeRange(): array
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $date = (string) $this->input('booking_date');
        $slots = $this->input('slots');

        if (is_array($slots) && $slots !== []) {
            $parsed = collect($slots)
                ->map(fn (string $slot): Carbon => Carbon::parse($date.' '.$slot, $timezone))
                ->sortBy(fn (Carbon $time): int => $time->timestamp)
                ->values();

            return [
                $parsed->first()->format('H:i:s'),
                $parsed->last()->copy()->addHour()->format('H:i:s'),
            ];
        }

        return [
            (string) $this->input('start_time'),
            (string) $this->input('end_time'),
        ];
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function parseRequestedRange(Validator $validator, string $date, string $timezone): array
    {
        $slots = $this->input('slots');

        if (is_array($slots) && $slots !== []) {
            $parsed = [];
            foreach ($slots as $slot) {
                $time = Carbon::parse($date.' '.(string) $slot, $timezone);
                if ($time->minute !== 0 || $time->second !== 0) {
                    $validator->errors()->add('slots', 'Slot booking harus menggunakan jam bulat.');

                    return [null, null];
                }
                $parsed[] = $time;
            }

            usort($parsed, fn (Carbon $a, Carbon $b): int => $a->timestamp <=> $b->timestamp);

            for ($i = 1, $count = count($parsed); $i < $count; $i++) {
                if (! $parsed[$i - 1]->copy()->addHour()->equalTo($parsed[$i])) {
                    $validator->errors()->add('slots', 'Slot yang dipilih harus berurutan (1 sampai 3 jam berturut-turut).');

                    return [null, null];
                }
            }

            return [$parsed[0], $parsed[count($parsed) - 1]->copy()->addHour()];
        }

        $startAt = Carbon::parse($date.' '.(string) $this->input('start_time'), $timezone);
        $endAt = Carbon::parse($date.' '.(string) $this->input('end_time'), $timezone);

        if ($startAt->minute !== 0 || $startAt->second !== 0 || $endAt->minute !== 0 || $endAt->second !== 0) {
            $validator->errors()->add('start_time', 'Slot booking harus menggunakan jam bulat.');

            return [null, null];
        }

        $hours = $startAt->diffInHours($endAt);
        if ($hours < 1 || $hours > 3) {
            $validator->errors()->add('end_time', 'Durasi booking minimal 1 jam dan maksimal 3 jam berurutan.');

            return [null, null];
        }

        return [$startAt, $endAt];
    }
}
