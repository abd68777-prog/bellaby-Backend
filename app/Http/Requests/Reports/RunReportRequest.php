<?php

namespace App\Http\Requests\Reports;

use App\Http\Requests\Concerns\ReadsPeriod;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Reports\Report;
use App\Support\Reports\ReportCatalogue;
use App\Support\Reports\ReportCriteria;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RunReportRequest extends FormRequest
{
    use ReadsPeriod;

    public function authorize(): bool
    {
        /** @var User $viewer */
        $viewer = $this->user();

        return $viewer->hasAnyPermission($this->report()->permissions());
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $filters = $this->report()->filters();
        // Refused, not ignored: the viewer would take the report for a filtered one.
        $id = fn (string $filter): array => [Rule::prohibitedIf(! in_array($filter, $filters, true)), 'integer'];

        return [
            'from' => ['date_format:Y-m-d'],
            'to' => ['date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')],
            'agent_id' => $id('agent_id'),
            'rep_id' => $id('rep_id'),
            'governorate_id' => $id('governorate_id'),
            'format' => ['in:json,pdf,xlsx'],
        ];
    }

    public function report(): Report
    {
        return app(ReportCatalogue::class)->find((string) $this->route('key')) ?? abort(404);
    }

    public function criteria(): ReportCriteria
    {
        [$from, $to] = $this->periodOr(app(BusinessCalendar::class)->currentMonth());
        $id = fn (string $filter): ?int => $this->filled($filter) ? $this->integer($filter) : null;

        return new ReportCriteria($from, $to, $id('agent_id'), $id('rep_id'), $id('governorate_id'));
    }
}
