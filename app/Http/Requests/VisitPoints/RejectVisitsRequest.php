<?php

namespace App\Http\Requests\VisitPoints;

use Illuminate\Foundation\Http\FormRequest;

class RejectVisitsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
