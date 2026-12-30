<?php

namespace App\Http\Requests\Tasks;

use App\Enums\ErrorCode;
use App\Http\Requests\Concerns\ReportsBusinessErrors;
use App\Http\Requests\Concerns\TakesTaskFields;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A note, files or both.
 */
class SubmitTaskRequest extends FormRequest
{
    use ReportsBusinessErrors;
    use TakesTaskFields;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:5000'],
            ...$this->attachmentRules(),
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (blank($this->input('note')) && blank($this->input('attachments'))) {
                $this->break($validator, 'note', ErrorCode::SubmissionEmpty);
            }
        }];
    }

    protected function businessCodes(): array
    {
        return [ErrorCode::SubmissionEmpty];
    }
}
