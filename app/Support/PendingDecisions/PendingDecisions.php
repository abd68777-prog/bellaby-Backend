<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Models\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything that waits for a user's decision, of all kinds, in one list.
 */
final readonly class PendingDecisions
{
    /**
     * @param  list<class-string<PendingDecisionSource<covariant Model>>>  $sourceClasses
     */
    public function __construct(
        #[Config('decisions.sources')] private array $sourceClasses,
    ) {}

    /**
     * The badge: the total of the unfiltered list.
     */
    public function countFor(User $user): int
    {
        return $this->summaryFor($user)['count'];
    }

    /**
     * How many there are, and since when the oldest waits.
     *
     * @return array{count: int, oldest_waiting_since: ?CarbonImmutable}
     */
    public function summaryFor(User $user): array
    {
        $rows = $user->checkPermissionTo('pending_decisions.view') ? $this->rows($user, $this->sourcesOf($user)) : null;
        $summary = $rows?->selectRaw('COUNT(*) AS total, MIN(waiting_since) AS oldest')->first();

        return [
            'count' => (int) ($summary->total ?? 0),
            'oldest_waiting_since' => isset($summary->oldest) ? CarbonImmutable::parse($summary->oldest) : null,
        ];
    }

    /**
     * The oldest first.
     *
     * @param  list<PendingDecisionKind>  $kinds  Every kind when empty.
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginateFor(User $user, array $kinds, int $perPage): LengthAwarePaginator
    {
        $sources = $this->sourcesOf($user)
            ->when($kinds !== [], fn (Collection $sources) => $sources->filter(
                fn (PendingDecisionSource $source): bool => in_array($source->kind(), $kinds, true),
            ));

        $rows = $this->rows($user, $sources);

        if ($rows === null) {
            return new LengthAwarePaginator([], 0, $perPage, options: ['path' => LengthAwarePaginator::resolveCurrentPath()]);
        }

        $page = $rows->orderBy('waiting_since')->orderBy('kind')->orderBy('ref_id')->paginate($perPage);

        return new LengthAwarePaginator(
            $this->describe($user, $sources, $page->getCollection()),
            $page->total(),
            $page->perPage(),
            $page->currentPage(),
            ['path' => $page->path()],
        );
    }

    /**
     * The sources whose decision the user may make.
     *
     * @return Collection<string, PendingDecisionSource<covariant Model>>
     */
    private function sourcesOf(User $user): Collection
    {
        $sources = new Collection;

        foreach ($this->sourceClasses as $class) {
            $source = app($class);

            if ($user->checkPermissionTo($source->permission())) {
                $sources->put($source->kind()->value, $source);
            }
        }

        return $sources;
    }

    /**
     * Every source's rows in one query, or null without sources.
     *
     * @param  Collection<string, PendingDecisionSource<covariant Model>>  $sources
     */
    private function rows(User $user, Collection $sources): ?Builder
    {
        $union = null;

        foreach ($sources as $source) {
            $rows = $source->rowsFor($user);
            $union = $union?->unionAll($rows) ?? $rows;
        }

        return $union === null ? null : DB::query()->fromSub($union, 'pending_decisions');
    }

    /**
     * Loads one page's records, kind by kind.
     *
     * @param  Collection<string, PendingDecisionSource<covariant Model>>  $sources
     * @param  Collection<int, \stdClass>  $rows
     * @return list<array<string, mixed>>
     */
    private function describe(User $user, Collection $sources, Collection $rows): array
    {
        $delegable = Permission::query()->where('is_delegable', true)->pluck('name')->all();
        $descriptions = [];

        foreach ($rows->groupBy('kind') as $kind => $ofKind) {
            $descriptions[$kind] = $sources[$kind]->describeMany($user, array_values($ofKind->pluck('ref_id')->all()));
        }

        $decisions = [];

        foreach ($rows as $row) {
            $description = $descriptions[$row->kind][$row->ref_id] ?? null;

            if ($description === null) {
                continue;
            }

            $source = $sources[$row->kind];
            $decisions[] = [
                'kind' => $row->kind,
                'ref_id' => $row->ref_id,
                'waiting_since' => CarbonImmutable::parse($row->waiting_since),
                'delegable' => in_array($source->permission(), $delegable, true),
                'screen' => $source->screen(),
                ...$description,
            ];
        }

        return $decisions;
    }
}
