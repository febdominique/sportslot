<?php

namespace App\Http\Requests\Admin;

use App\Enums\DayType;
use App\Models\Field;
use App\Models\FieldPrice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFieldPriceRequest extends FormRequest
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
            'day_type' => ['required', Rule::in(DayType::values())],
            'start_time' => ['required', 'date_format:H:i,H:i:s', 'regex:/^\d{2}:00(:00)?$/'],
            'end_time' => ['required', 'date_format:H:i,H:i:s', 'regex:/^\d{2}:00(:00)?$/', 'after:start_time'],
            'price' => ['required', 'integer', 'min:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'day_type.required' => 'Tipe hari wajib dipilih.',
            'day_type.in' => 'Tipe hari tidak valid.',
            'start_time.required' => 'Jam mulai wajib diisi.',
            'start_time.date_format' => 'Format jam mulai harus JJ:MM.',
            'start_time.regex' => 'Jam mulai harus menggunakan jam bulat (menit 00).',
            'end_time.required' => 'Jam selesai wajib diisi.',
            'end_time.date_format' => 'Format jam selesai harus JJ:MM.',
            'end_time.regex' => 'Jam selesai harus menggunakan jam bulat (menit 00).',
            'end_time.after' => 'Jam selesai harus lebih besar dari jam mulai.',
            'price.required' => 'Harga per jam wajib diisi.',
            'price.integer' => 'Harga harus berupa angka bulat.',
            'price.min' => 'Harga minimal Rp 1.000.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Field|null $field */
                $field = $this->route('field');
                if (! $field) {
                    return;
                }

                $dayType = DayType::from((string) $this->input('day_type'));
                /** @var FieldPrice|null $currentPrice */
                $currentPrice = $this->route('price');

                $hasOverlap = $field->prices()
                    ->forDayType($dayType)
                    ->overlappingTime((string) $this->input('start_time'), (string) $this->input('end_time'))
                    ->when($currentPrice, fn ($query) => $query->whereKeyNot($currentPrice->id))
                    ->exists();

                if ($hasOverlap) {
                    $validator->errors()->add(
                        'start_time',
                        'Rentang jam harga bertumpang tindih dengan tarif yang sudah ada untuk tipe hari ini.'
                    );
                }
            },
        ];
    }
}
