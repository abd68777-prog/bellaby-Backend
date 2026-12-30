<?php

namespace App\Http\Requests\Expenses;

use App\Http\Requests\Concerns\ReadsMonthInPath;
use App\Http\Requests\Items\StorePricePeriodRequest;
use Illuminate\Foundation\Http\FormRequest;

class SaveExpensesRequest extends FormRequest
{
    use NamesExpenseLines, ReadsMonthInPath;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'list', 'min:1'],
            'lines.*.category_id' => ['required', 'integer', 'distinct'],
            'lines.*.actual' => ['required', 'string', 'regex:'.StorePricePeriodRequest::AMOUNT_PATTERN],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->lineNames('actual');
    }
}
