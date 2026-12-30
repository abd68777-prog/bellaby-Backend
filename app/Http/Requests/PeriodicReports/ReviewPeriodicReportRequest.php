<?php

namespace App\Http\Requests\PeriodicReports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Finding something wrong needs saying what.
 */
class ReviewPeriodicReportRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $isFine = $this->boolean('is_complete') && ! $this->boolean('needs_verification');

        return [
            'is_complete' => ['required', 'boolean'],
            'needs_verification' => ['required', 'boolean'],
            'notes' => [Rule::requiredIf(! $isFine), 'nullable', 'string', 'max:5000'],
        ];
    }
}
