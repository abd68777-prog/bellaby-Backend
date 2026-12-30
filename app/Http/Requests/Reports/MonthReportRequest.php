<?php

namespace App\Http\Requests\Reports;

use App\Http\Requests\Concerns\ReadsMonth;
use Illuminate\Foundation\Http\FormRequest;

class MonthReportRequest extends FormRequest
{
    use ReadsMonth;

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
}
