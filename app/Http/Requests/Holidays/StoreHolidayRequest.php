<?php

namespace App\Http\Requests\Holidays;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreHolidayRequest extends FormRequest
{
    /**
     * The longest holiday one request adds, against a mistyped year.
     */
    private const int MAX_DAYS = 31;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $date = $this->input('date');
        $latest = is_string($date) && CarbonImmutable::hasFormat($date, 'Y-m-d')
            ? CarbonImmutable::parse($date)->addDays(self::MAX_DAYS - 1)->format('Y-m-d')
            : null;

        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:150'],
            'to' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:date', Rule::when($latest !== null, 'before_or_equal:'.$latest)],
        ];
    }
}
