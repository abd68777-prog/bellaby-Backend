<?php

namespace App\Http\Requests\DailyReports;

use App\Enums\RatingScale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RateDailyReportRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'score' => ['required', Rule::enum(RatingScale::class)],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
