<?php

namespace App\Http\Requests\Deliveries;

use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The period is a month, or from and to; without either, the current month.
 */
class ListReceivablesRequest extends FormRequest
{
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
        $calendar = app(BusinessCalendar::class);

        if (! $this->filled('from') && ! $this->filled('to')) {
            $first = CarbonImmutable::parse(($this->string('month')->toString() ?: $calendar->currentMonth()).'-01');

            return [$first->toDateString(), $first->endOfMonth()->toDateString()];
        }

        // An open end reaches as far as the column does.
        return [$this->string('from')->toString() ?: '1000-01-01', $this->string('to')->toString() ?: '9999-12-31'];
    }
}
