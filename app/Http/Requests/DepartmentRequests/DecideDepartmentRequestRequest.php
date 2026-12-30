<?php

namespace App\Http\Requests\DepartmentRequests;

use App\Models\DepartmentRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideDepartmentRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['ACCEPTED', 'REJECTED'])],
            'reply' => ['required_if:decision,REJECTED', 'nullable', 'string', 'max:'.DepartmentRequest::MAX_REPLY],
        ];
    }
}
