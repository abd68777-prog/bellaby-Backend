<?php

namespace App\Http\Requests\Reports;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Support\BusinessCalendar;
use Illuminate\Foundation\Http\FormRequest;

class MonthReportRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m'],
            'format' => ['in:json,xlsx'],
        ];
    }

    public function month(): string
    {
        return $this->validated('month');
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
