<?php

namespace App\Http\Requests\VisitPoints;

use Illuminate\Foundation\Http\FormRequest;

class ReactivateVisitPointRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
