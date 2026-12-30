<?php

namespace App\Http\Requests\PeriodicReports;

use App\Enums\Department;
use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Http\Requests\ListRequest;
use App\Models\PeriodicReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Without a scope, all that the user sees.
 */
class ListPeriodicReportsRequest extends ListRequest
{
    public function authorize(): bool
    {
        $viewer = $this->actor();

        return match ($this->query('scope')) {
            'to_review' => $viewer->checkPermissionTo(PeriodicReport::REVIEW),
            'to_decide' => $viewer->checkPermissionTo(PeriodicReport::DECIDE),
            'all' => PeriodicReport::areAllSeenBy($viewer),
            default => true,
        };
    }

    /**
     * @param  Builder<PeriodicReport>  $query
     * @return Builder<PeriodicReport>
     */
    public function applyFilters(Builder $query): Builder
    {
        $viewer = $this->actor();
        $query->visibleTo($viewer)->where($this->safe()->only(['kind', 'status', 'department']));

        match ($this->validated('scope')) {
            'mine' => $query->where('author_id', $viewer->id),
            'to_review' => $query->where('status', ReportStatus::Submitted),
            'to_decide' => $query->awaitingDecisionOf($viewer),
            default => $query,
        };

        return $query
            ->when($this->validated('q') !== null, fn (Builder $query) => $query->whereHas('author', fn (Builder $author) => $this->applySearch($author, ['users.name'])))
            ->when($this->validated('from') !== null, fn (Builder $query) => $query->where('period_end', '>=', $this->validated('from')))
            ->when($this->validated('to') !== null, fn (Builder $query) => $query->where('period_end', '<=', $this->validated('to')));
    }

    protected function sorts(): array
    {
        return ['period_end' => 'period_end'];
    }

    protected function defaultSort(): string
    {
        return '-period_end';
    }

    protected function filters(): array
    {
        return [
            'kind' => [Rule::enum(ReportKind::class)],
            'status' => [Rule::enum(ReportStatus::class)],
            'department' => [Rule::enum(Department::class)],
            'scope' => [Rule::in(['mine', 'to_review', 'to_decide', 'all'])],
        ];
    }

    private function actor(): User
    {
        /** @var User */
        return $this->user();
    }
}
