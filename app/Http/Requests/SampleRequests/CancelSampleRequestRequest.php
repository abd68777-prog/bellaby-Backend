<?php

namespace App\Http\Requests\SampleRequests;

use Illuminate\Foundation\Http\FormRequest;

class CancelSampleRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:1000']];
    }
}
