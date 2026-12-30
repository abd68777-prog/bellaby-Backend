<?php

namespace App\Http\Requests\Concerns;

use App\Support\BusinessCalendar;

/**
 * For what rates the employees: a change starts next month at the earliest, so
 * that no month changes its rules half way.
 */
trait TakesEffectiveMonth
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['effective_month.after_or_equal' => __('validation.custom.effective_month.begun')];
    }

    /**
     * @return list<string>
     */
    private function effectiveMonthRules(): array
    {
        return ['bail', 'required', 'date_format:Y-m', 'after_or_equal:'.app(BusinessCalendar::class)->nextMonth()];
    }
}
