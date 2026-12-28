<?php

namespace App\Http\Requests\Auth;

class VerifyOtpRequest extends RequestOtpRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
            'device_id' => ['required', 'string', 'max:100'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'app_version' => ['required', 'string', 'max:20'],
        ];
    }
}
