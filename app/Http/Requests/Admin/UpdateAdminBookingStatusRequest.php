<?php

namespace App\Http\Requests\Admin;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAdminBookingStatusRequest extends FormRequest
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
            'status' => ['required', Rule::in([BookingStatus::Completed->value, BookingStatus::Cancelled->value])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status tujuan wajib dipilih.',
            'status.in' => 'Status tujuan tidak valid.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Booking|null $booking */
                $booking = $this->route('booking');
                if (! $booking) {
                    return;
                }

                $target = BookingStatus::from((string) $this->input('status'));
                if (! $booking->status->canTransitionTo($target)) {
                    $validator->errors()->add(
                        'status',
                        "Status {$booking->status->label()} tidak dapat diubah ke {$target->label()}."
                    );

                    return;
                }

                if (
                    $booking->status === BookingStatus::Paid
                    && $target === BookingStatus::Completed
                    && $booking->booking_date !== null
                ) {
                    $timezone = config('app.timezone', 'Asia/Jakarta');
                    $now = now($timezone);
                    $endAt = Carbon::parse(
                        $booking->booking_date->toDateString().' '.$booking->end_time,
                        $timezone
                    );

                    if ($endAt->gt($now)) {
                        $validator->errors()->add(
                            'status',
                            'Booking belum dapat ditandai selesai sebelum waktu selesai jadwal terlewati.'
                        );
                    }
                }
            },
        ];
    }
}
