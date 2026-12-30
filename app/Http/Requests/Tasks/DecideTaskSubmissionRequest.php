<?php

namespace App\Http\Requests\Tasks;

use App\Enums\TaskSubmissionDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Refusing needs why.
 */
class DecideTaskSubmissionRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::enum(TaskSubmissionDecision::class)],
            'reason' => ['required_if:decision,REJECTED', 'nullable', 'string', 'max:1000'],
        ];
    }
}
