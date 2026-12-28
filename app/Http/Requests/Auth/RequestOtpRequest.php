<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class RequestOtpRequest extends FormRequest
{
    /**
     * The contract's `Phone`.
     */
    public const string PHONE_PATTERN = '/\A\+[0-9]{8,15}\z/';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:'.self::PHONE_PATTERN],
        ];
    }
}
