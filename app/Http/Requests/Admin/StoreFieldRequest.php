<?php

namespace App\Http\Requests\Admin;

use App\Enums\SportType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFieldRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'sport_type' => ['required', Rule::in(SportType::values())],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'open_time' => ['required', 'date_format:H:i,H:i:s', 'regex:/^\d{2}:00(:00)?$/'],
            'close_time' => ['required', 'date_format:H:i,H:i:s', 'regex:/^\d{2}:00(:00)?$/', 'after:open_time'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama lapangan wajib diisi.',
            'name.max' => 'Nama lapangan maksimal 255 karakter.',
            'sport_type.required' => 'Jenis olahraga wajib dipilih.',
            'sport_type.in' => 'Jenis olahraga tidak valid.',
            'image.image' => 'File harus berupa gambar.',
            'image.mimes' => 'Format gambar harus jpg, jpeg, png, atau webp.',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
            'open_time.required' => 'Jam buka wajib diisi.',
            'open_time.date_format' => 'Format jam buka harus JJ:MM.',
            'open_time.regex' => 'Jam buka harus menggunakan jam bulat (menit 00).',
            'close_time.required' => 'Jam tutup wajib diisi.',
            'close_time.date_format' => 'Format jam tutup harus JJ:MM.',
            'close_time.regex' => 'Jam tutup harus menggunakan jam bulat (menit 00).',
            'close_time.after' => 'Jam tutup harus lebih besar dari jam buka.',
        ];
    }
}
