<?php

namespace App\Http\Requests\Deliveries;

use App\Http\Requests\Concerns\ReadsPeriod;
use App\Support\BusinessCalendar;
use App\Support\Receivables;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The period is a month, or from and to; without either, the current month.
 */
class ListReceivablesRequest extends FormRequest
{
    use ReadsPeriod;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'agent_id' => ['integer'],
            'region_id' => ['integer'],
            'month' => ['date_format:Y-m', 'prohibits:from,to'],
            'from' => ['date_format:Y-m-d'],
            'to' => ['date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')],
        ];
    }

    /**
     * @return array{string, string} The first and last day, Y-m-d.
     */
    public function period(): array
    {
        [$from, $to] = $this->periodOr($this->string('month')->toString() ?: app(BusinessCalendar::class)->currentMonth());

        return [$from ?? Receivables::FIRST_DAY, $to ?? Receivables::LAST_DAY];
    }
}
