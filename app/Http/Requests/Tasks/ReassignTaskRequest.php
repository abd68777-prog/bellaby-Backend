<?php

namespace App\Http\Requests\Tasks;

use App\Http\Requests\Concerns\TakesTaskFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Whether `due_at` is needed depends on the task: see `App\Actions\SaveTask`.
 */
class ReassignTaskRequest extends FormRequest
{
    use TakesTaskFields;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'assignee_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:1000'],
            'due_at' => ['nullable', ...self::DUE_AT],
        ];
    }
}
