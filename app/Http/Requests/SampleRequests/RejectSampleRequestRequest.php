<?php

namespace App\Http\Requests\SampleRequests;

use Illuminate\Foundation\Http\FormRequest;

class RejectSampleRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
