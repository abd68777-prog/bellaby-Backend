<?php

namespace App\Support;

use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Models\Flag;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

/**
 * The flags by the person they are on: whoever has the most open ones first.
 */
final class FlagSubjects
{
    /**
     * One row for each person. The open flags are counted whatever the
     * statuses, which choose who is listed and what the total counts.
     *
     * @param  list<FlagStatus>  $statuses  Empty for all of them.
     * @return Collection<int, array{user: User, open_count: int, total_count: int, nearest_due_at: ?CarbonImmutable}>
     */
    public function summary(array $statuses, ?FlagType $type): Collection
    {
        $groups = $this->groups($this->ofType($type)->when($statuses !== [], fn (Builder $query) => $query->whereIn('status', $statuses)), $type);
        $people = User::query()->findMany($groups->pluck('subject_user_id'));

        return $groups->map(fn (array $group): array => [
            'user' => $people->findOrFail($group['subject_user_id']),
            'open_count' => $group['open'],
            'total_count' => $group['total'],
            'nearest_due_at' => $group['nearest_due_at'],
        ]);
    }

    /**
     * Keeps the flags of a person on one page, unless they are more than a page
     * holds.
     *
     * @param  Builder<Flag>  $flags  Filtered.
     * @return LengthAwarePaginator<int, Flag>
     */
    public function paginate(Builder $flags, ?FlagType $type, int $perPage): LengthAwarePaginator
    {
        $groups = $this->groups($flags, $type);
        $pages = $this->pages($groups, $perPage);
        $current = Paginator::resolveCurrentPage();

        return new UnevenPaginator($this->rows($flags, $pages[$current - 1] ?? []), (int) $groups->sum('total'), $perPage, $current, count($pages));
    }

    /**
     * @param  Builder<Flag>  $flags
     * @return Collection<int, array{subject_user_id: int, total: int, latest: string, open: int, nearest_due_at: ?CarbonImmutable}>
     */
    private function groups(Builder $flags, ?FlagType $type): Collection
    {
        $open = $this->ofType($type)
            ->where('status', FlagStatus::Open)
            ->toBase()
            ->groupBy('subject_user_id')
            ->selectRaw('subject_user_id, COUNT(*) AS open_count, MIN(due_at) AS nearest_due_at')
            ->get()
            ->keyBy('subject_user_id');

        return (clone $flags)->toBase()
            ->groupBy('subject_user_id')
            ->selectRaw('subject_user_id, COUNT(*) AS total, MAX(created_at) AS latest')
            ->get()
            ->map(function (\stdClass $row) use ($open): array {
                $waiting = $open->get($row->subject_user_id);

                return [
                    'subject_user_id' => (int) $row->subject_user_id,
                    'total' => (int) $row->total,
                    'latest' => (string) $row->latest,
                    'open' => (int) ($waiting->open_count ?? 0),
                    'nearest_due_at' => isset($waiting->nearest_due_at) ? CarbonImmutable::parse($waiting->nearest_due_at) : null,
                ];
            })
            ->sortBy([['open', 'desc'], ['latest', 'desc'], ['subject_user_id', 'desc']])
            ->values();
    }

    /**
     * @return Builder<Flag>
     */
    private function ofType(?FlagType $type): Builder
    {
        return Flag::query()->when($type !== null, fn (Builder $query) => $query->where('type', $type));
    }

    /**
     * @param  Collection<int, array{subject_user_id: int, total: int, latest: string, open: int, nearest_due_at: ?CarbonImmutable}>  $groups
     * @return list<list<array{subject_user_id: int, offset: int, limit: int}>> The part of each person's flags that each page shows.
     */
    private function pages(Collection $groups, int $perPage): array
    {
        $pages = [];
        $room = 0;

        foreach ($groups as $group) {
            if ($group['total'] > $room) {
                $room = 0;
            }

            for ($offset = 0; $offset < $group['total']; $offset += $limit) {
                if ($room === 0) {
                    $pages[] = [];
                    $room = $perPage;
                }

                $limit = min($room, $group['total'] - $offset);
                $pages[count($pages) - 1][] = ['subject_user_id' => $group['subject_user_id'], 'offset' => $offset, 'limit' => $limit];
                $room -= $limit;
            }
        }

        return $pages;
    }

    /**
     * Only the first part of a page can be the rest of a longer one, so all the
     * others are read together.
     *
     * @param  Builder<Flag>  $flags
     * @param  list<array{subject_user_id: int, offset: int, limit: int}>  $parts
     * @return Collection<int, Flag>
     */
    private function rows(Builder $flags, array $parts): Collection
    {
        if ($parts === []) {
            return new Collection;
        }

        $first = array_shift($parts);
        $newest = fn (): Builder => (clone $flags)->orderByDesc('created_at')->orderByDesc('id');
        $rows = $newest()->where('subject_user_id', $first['subject_user_id'])->offset($first['offset'])->limit($first['limit'])->get();

        if ($parts === []) {
            return $rows->toBase();
        }

        $others = $newest()->whereIn('subject_user_id', array_column($parts, 'subject_user_id'))->get()->groupBy('subject_user_id');

        return $rows->toBase()->concat(array_merge(...array_map(fn (array $part): array => $others->get($part['subject_user_id'], new Collection)->all(), $parts)));
    }
}
