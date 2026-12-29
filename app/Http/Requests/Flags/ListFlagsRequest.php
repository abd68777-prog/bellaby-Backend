<?php

namespace App\Http\Requests\Flags;

use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Http\Requests\ListRequest;
use App\Models\Flag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListFlagsRequest extends ListRequest
{
    private const string BY_SUBJECT = 'subject';

    /**
     * @param  Builder<Flag>  $query
     * @return Builder<Flag>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applyPeriod($query, 'created_at')
            ->where($filters->only(['type', 'subject_user_id', 'ref_type', 'ref_id']))
            ->when($filters->has('status'), fn (Builder $query) => $query->whereIn('status', $filters['status']))
            ->when($filters->has('near_deadline'), fn (Builder $query) => $this->boolean('near_deadline')
                ? $query->nearDeadline()
                : $query->whereNotIn('id', Flag::query()->nearDeadline()->select('id')));
    }

    /**
     * Whether the flags of a person come together, which pages them otherwise.
     */
    public function isBySubject(): bool
    {
        return $this->validated('sort') === self::BY_SUBJECT;
    }

    public function type(): ?FlagType
    {
        return $this->enum('type', FlagType::class);
    }

    protected function sorts(): array
    {
        return [
            'created_at' => 'created_at',
            // A closed flag has no deadline left, and comes last.
            'due_at' => fn (Builder $query) => $query->orderByRaw('due_at IS NULL')->orderBy('due_at'),
            // Paged by App\Support\FlagSubjects.
            self::BY_SUBJECT => fn (Builder $query) => $query,
        ];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function listFilters(): array
    {
        return ['status'];
    }

    protected function booleanFilters(): array
    {
        return ['near_deadline'];
    }

    protected function filters(): array
    {
        return [
            'type' => [Rule::enum(FlagType::class)],
            'subject_user_id' => ['integer'],
            'ref_type' => [Rule::enum(FlagRefType::class)],
            'ref_id' => ['integer'],
            'status' => ['array'],
            'status.*' => [Rule::enum(FlagStatus::class)],
            'near_deadline' => ['boolean'],
        ];
    }
}
