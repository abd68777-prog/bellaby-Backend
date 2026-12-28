<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class StoreDeviceChangeRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'device_token' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
