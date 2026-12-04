<?php

namespace App\Http\Requests\Admin;

class UpdateFieldRequest extends StoreFieldRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'remove_image' => ['nullable', 'boolean'],
        ]);
    }
}
