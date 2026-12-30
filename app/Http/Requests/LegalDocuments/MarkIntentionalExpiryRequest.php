<?php

namespace App\Http\Requests\LegalDocuments;

use Illuminate\Foundation\Http\FormRequest;

class MarkIntentionalExpiryRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
