<?php

namespace App\Http\Requests\PeriodicReports;

use App\Enums\ExecReportDecision;
use App\Support\BusinessCalendar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecidePeriodicReportRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(BusinessCalendar $calendar): array
    {
        return [
            'decision' => ['required', Rule::enum(ExecReportDecision::class)],
            'notes' => ['nullable', 'string', 'max:5000'],
            'required_action' => ['required_if:decision,APPROVE_WITH_FOLLOW_UP,RETURN_FOR_EDIT,REQUEST_INFO', 'nullable', 'string', 'max:5000'],
            'required_action_due' => ['prohibited_unless:decision,APPROVE_WITH_FOLLOW_UP', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$calendar->today()],
            'admin_decision' => ['required_if:decision,APPROVE_WITH_ADMIN_DECISION', 'nullable', 'string', 'max:5000'],
        ];
    }
}
