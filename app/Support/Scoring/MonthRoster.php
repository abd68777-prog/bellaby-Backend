<?php

namespace App\Support\Scoring;

use App\Enums\Kpi;
use App\Enums\SystemRole;
use App\Models\KpiWeightSet;
use App\Models\ManualRating;
use App\Models\MonthClosing;
use App\Models\MonthlyScore;
use App\Models\User;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who is rated for a month: whoever has an account when it ends, by the role
 * they have then. For the current month, whoever has one now.
 */
final readonly class MonthRoster
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * The rows kept when the month ended, or what they would be now. Their
     * figures are empty until the month is closed.
     *
     * @return Collection<int, MonthlyScore>
     */
    public function of(string $month): Collection
    {
        $kept = MonthlyScore::query()->where('month', $month)->with('user.roles')->get();

        return $kept->isEmpty() ? $this->current($month) : $kept;
    }

    /**
     * Keeps who is rated for a month that is over. Once: a role given later is
     * for the months after.
     */
    public function keep(string $month): void
    {
        DB::transaction(function () use ($month): void {
            MonthClosing::lock($month);

            if (MonthlyScore::query()->where('month', $month)->doesntExist()) {
                $this->current($month)->each(fn (MonthlyScore $score) => $score->save());
            }
        });
    }

    /**
     * Those the executive must still rate, by name.
     *
     * @return Collection<int, User>
     */
    public function missingRatings(string $month): Collection
    {
        $rated = ManualRating::query()->where('month', $month)->pluck('user_id');

        return new Collection($this->of($month)
            ->filter(fn (MonthlyScore $score): bool => $score->has_manual_item && ! $rated->contains($score->user_id))
            ->map(fn (MonthlyScore $score): User => $score->user)
            ->sortBy(['name', 'id'])
            ->values());
    }

    /**
     * The months (Y-m) that are over and not closed, the oldest first.
     *
     * @return list<string>
     */
    public function monthsToClose(): array
    {
        $last = MonthClosing::lastClosed();
        $firstAccount = $last === null ? User::query()->min('created_at') : null;

        if ($last === null && $firstAccount === null) {
            return [];
        }

        $month = $last === null
            ? $this->calendar->monthOf(CarbonImmutable::parse($firstAccount))
            : $this->after($last);

        for ($months = []; $month < $this->calendar->currentMonth(); $month = $this->after($month)) {
            $months[] = $month;
        }

        return $months;
    }

    private function after(string $month): string
    {
        return CarbonImmutable::parse("{$month}-01")->addMonth()->format('Y-m');
    }

    /**
     * @return Collection<int, MonthlyScore>
     */
    private function current(string $month): Collection
    {
        $end = $this->calendar->endOfMonth($month);
        $weights = KpiWeightSet::allInForce($month);
        $users = User::query()
            ->where('created_at', '<', $end)
            ->where(fn (Builder $open) => $open->whereNull('deactivated_at')->orWhere('deactivated_at', '>=', $end))
            ->with('roles')
            ->orderBy('id')
            ->get();
        $rows = new Collection;

        foreach ($users as $user) {
            $role = SystemRole::tryFrom((string) $user->roles->first()?->name);

            if ($role !== null && in_array($role, SystemRole::rated(), true)) {
                $score = new MonthlyScore([
                    'user_id' => $user->id,
                    'month' => $month,
                    'role_key' => $role,
                    'has_manual_item' => ($weights->get($role->value)?->orderedWeights()[Kpi::ManualRating->value] ?? 0) > 0,
                ]);
                $rows->push($score->setRelation('user', $user));
            }
        }

        return $rows;
    }
}
