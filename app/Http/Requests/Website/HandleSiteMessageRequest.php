<?php

namespace App\Http\Requests\Website;

use Illuminate\Foundation\Http\FormRequest;

class HandleSiteMessageRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['note' => ['required', 'string', 'max:1000']];
    }
}
