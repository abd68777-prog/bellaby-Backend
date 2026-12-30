<?php

namespace App\Http\Requests\PeriodicReports;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What the report still lacks is checked by `App\Actions\SavePeriodicReport`.
 */
class SubmitPeriodicReportRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['declaration_confirmed' => ['required', 'boolean']];
    }
}
