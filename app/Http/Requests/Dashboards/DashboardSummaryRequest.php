<?php

namespace App\Http\Requests\Dashboards;

use App\Enums\DashboardKind;
use App\Http\Requests\Concerns\ReadsMonth;
use App\Models\User;
use App\Support\Dashboards\Dashboard;
use App\Support\Dashboards\DashboardCatalogue;
use App\Support\Dashboards\DashboardCriteria;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardSummaryRequest extends FormRequest
{
    use ReadsMonth;

    /**
     * The route lets in whoever may open any of the boards. An unknown `kind`
     * goes on to the rules.
     */
    public function authorize(): bool
    {
        $kind = $this->kind();

        return $kind === null || $this->viewer()->checkPermissionTo($kind->permission());
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $filters = $this->dashboard()->filters();
        // Refused, not ignored: the viewer would take the board for a filtered one.
        $only = fn (string $filter, string $rule): array => [Rule::prohibitedIf(! in_array($filter, $filters, true)), $rule];

        return [
            'kind' => ['string', Rule::enum(DashboardKind::class)],
            'month' => $only('month', 'date_format:Y-m'),
            'agent_id' => $only('agent_id', 'integer'),
            'rep_id' => $only('rep_id', 'integer'),
            'governorate_id' => $only('governorate_id', 'integer'),
            // A board is of a month. Any other period is for the reports.
            'from' => ['prohibited'],
            'to' => ['prohibited'],
        ];
    }

    public function dashboard(): Dashboard
    {
        $dashboards = app(DashboardCatalogue::class);
        $kind = $this->kind();

        return ($kind === null ? $dashboards->firstOpenTo($this->viewer()) : $dashboards->find($kind)) ?? abort(403);
    }

    public function criteria(): DashboardCriteria
    {
        $id = fn (string $filter): ?int => $this->filled($filter) ? $this->integer($filter) : null;

        return new DashboardCriteria($this->month(), $id('agent_id'), $id('rep_id'), $id('governorate_id'));
    }

    private function kind(): ?DashboardKind
    {
        $kind = $this->query('kind');

        return is_string($kind) ? DashboardKind::tryFrom($kind) : null;
    }

    private function viewer(): User
    {
        /** @var User */
        return $this->user();
    }
}
