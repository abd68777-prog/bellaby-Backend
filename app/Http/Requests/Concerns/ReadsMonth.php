<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Support\BusinessCalendar;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A `month` that has begun, the current one when none is sent.
 *
 * @mixin FormRequest
 */
trait ReadsMonth
{
    /**
     * @return string Y-m.
     */
    public function month(): string
    {
        return $this->validated('month') ?? app(BusinessCalendar::class)->currentMonth();
    }

    /**
     * @throws ApiException When the month has not begun.
     */
    protected function passedValidation(): void
    {
        if ($this->month() > app(BusinessCalendar::class)->currentMonth()) {
            throw ApiException::forField(ErrorCode::MonthInFuture, 'month');
        }
    }
}
