<?php

namespace App\Http\Requests\Investigations;

use App\Enums\InvestigationStatus;
use App\Http\Requests\ListRequest;
use App\Models\Investigation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListInvestigationsRequest extends ListRequest
{
    /**
     * Any of the seven stages.
     */
    private const string IN_PROGRESS = 'IN_PROGRESS';

    /**
     * @param  Builder<Investigation>  $query
     * @return Builder<Investigation>
     */
    public function applyFilters(Builder $query): Builder
    {
        /** @var User $viewer */
        $viewer = $this->user();
        $filters = $this->safe();

        return $query
            ->visibleTo($viewer)
            ->when($filters->has('user_id'), fn (Builder $query) => $query->where('subject_user_id', $filters['user_id']))
            ->when($filters->has('status'), fn (Builder $query) => $query->whereIn('status', $this->statuses($filters['status'])))
            ->when($this->validated('q') !== null, fn (Builder $query) => $query->where(fn (Builder $either) => $this
                ->applySearch($either, ['title'])
                ->orWhereHas('subject', fn (Builder $subject) => $this->applySearch($subject, ['name']))));
    }

    protected function sorts(): array
    {
        return ['created_at' => 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function listFilters(): array
    {
        return ['status'];
    }

    protected function filters(): array
    {
        return [
            'status' => ['array'],
            'status.*' => [Rule::in([self::IN_PROGRESS, ...array_column(InvestigationStatus::cases(), 'value')])],
            'user_id' => ['integer'],
        ];
    }

    /**
     * @param  list<string>  $statuses
     * @return list<string>
     */
    private function statuses(array $statuses): array
    {
        return in_array(self::IN_PROGRESS, $statuses, true)
            ? [...$statuses, ...array_column(InvestigationStatus::inProgress(), 'value')]
            : $statuses;
    }
}
