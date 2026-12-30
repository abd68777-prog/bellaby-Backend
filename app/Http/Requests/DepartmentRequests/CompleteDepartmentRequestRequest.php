<?php

namespace App\Http\Requests\DepartmentRequests;

use App\Models\DepartmentRequest;
use Illuminate\Foundation\Http\FormRequest;

class CompleteDepartmentRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reply' => ['nullable', 'string', 'max:'.DepartmentRequest::MAX_REPLY]];
    }
}
