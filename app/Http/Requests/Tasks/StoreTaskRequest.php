<?php

namespace App\Http\Requests\Tasks;

use App\Enums\Priority;
use App\Http\Requests\Concerns\TakesTaskFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Who may be the assignee is checked by `App\Actions\SaveTask`.
 */
class StoreTaskRequest extends FormRequest
{
    use TakesTaskFields;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'assignee_id' => ['required', 'integer'],
            'due_at' => ['required', ...self::DUE_AT],
            // There are no department requests to name yet (BE-43).
            'department_request_id' => ['nullable', 'integer', Rule::in([])],
            ...$this->attachmentRules(),
        ];
    }
}
