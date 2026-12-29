<?php

namespace App\Http\Requests\Deductions;

use Illuminate\Foundation\Http\FormRequest;

class ReverseDeductionRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
