<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;

class ExpiryAlertsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'within_days' => ['integer', 'min:0', 'max:3650'],
            'location_id' => ['integer'],
        ];
    }
}
