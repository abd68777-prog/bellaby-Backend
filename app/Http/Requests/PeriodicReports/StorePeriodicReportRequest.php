<?php

namespace App\Http\Requests\PeriodicReports;

use App\Enums\ReportKind;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\PeriodicReports\ReportAuthors;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An optional report, of days that have come.
 */
class StorePeriodicReportRequest extends FormRequest
{
    public function authorize(ReportAuthors $authors, #[CurrentUser] User $user): bool
    {
        return $authors->ownershipOf($user) !== null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(BusinessCalendar $calendar): array
    {
        return [
            'kind' => ['required', Rule::in([ReportKind::Daily, ReportKind::Weekly, ReportKind::Exceptional])],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:'.$calendar->today()],
        ];
    }
}
