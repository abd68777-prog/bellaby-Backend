<?php

namespace App\Http\Requests\Investigations;

use Illuminate\Foundation\Http\FormRequest;

class CloseNoViolationRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
