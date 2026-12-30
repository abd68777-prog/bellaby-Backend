<?php

namespace App\Http\Requests\Expenses;

use App\Http\Requests\Items\StorePricePeriodRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * For any month, one that has not begun too.
 */
class SaveBudgetRequest extends FormRequest
{
    use NamesExpenseLines;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'list', 'min:1'],
            'lines.*.category_id' => ['required', 'integer', 'distinct'],
            'lines.*.budget' => ['present', 'nullable', 'string', 'regex:'.StorePricePeriodRequest::AMOUNT_PATTERN],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->lineNames('budget');
    }
}
