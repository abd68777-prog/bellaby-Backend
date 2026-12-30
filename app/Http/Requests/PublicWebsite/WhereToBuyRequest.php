<?php

namespace App\Http\Requests\PublicWebsite;

use Illuminate\Foundation\Http\FormRequest;

class WhereToBuyRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['governorate_id' => ['nullable', 'integer']];
    }
}
