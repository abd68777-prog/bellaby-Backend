<?php

namespace App\Http\Requests\Scoring;

use App\Enums\MonthWinnerKind;
use App\Http\Requests\Concerns\ReadsMonthInPath;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApproveMonthWinnerRequest extends FormRequest
{
    use ReadsMonthInPath;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(MonthWinnerKind::class)],
            'group_id' => ['nullable', 'integer', Rule::requiredIf($this->input('kind') === MonthWinnerKind::Employee->value)],
            'subject_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
