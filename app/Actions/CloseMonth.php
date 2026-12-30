<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\MonthWinnerKind;
use App\Enums\NotificationType;
use App\Enums\ScoreStatus;
use App\Enums\SystemRole;
use App\Models\MonthClosing;
use App\Models\MonthlyCustomerScore;
use App\Models\MonthlyScore;
use App\Models\MonthWinner;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\BusinessCalendar;
use App\Support\Dashboards\MonthStatus;
use App\Support\Expenses\MonthBudget;
use App\Support\Scoring\CustomerScores;
use App\Support\Scoring\MonthRoster;
use App\Support\Scoring\MonthScores;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Closes a month: its scores are kept as they are, its manual ratings,
 * deductions, budget and expenses no longer change, and its winners wait for approval.
 */
final readonly class CloseMonth
{
    public function __construct(
        private MonthScores $scores,
        private MonthRoster $roster,
        private MonthStatus $months,
        private CustomerScores $customers,
        private BusinessCalendar $calendar,
        private MonthBudget $budget,
    ) {}

    /**
     * @return bool Whether it is closed now. Not before its fifth work day of grace is over, nor while a rating or an expense is missing.
     */
    public function handle(string $month): bool
    {
        return DB::transaction(function () use ($month): bool {
            $closing = MonthClosing::lock($month);

            if ($closing->closed_at !== null) {
                return true;
            }

            if ($this->calendar->today() <= $this->months->fifthWorkDay($month) || $this->roster->missingRatings($month)->isNotEmpty() || $this->budget->missing($month)->isNotEmpty()) {
                return false;
            }

            $scores = $this->scores->of($month);
            $scores->each(fn (MonthlyScore $score) => $score->fill(['status' => ScoreStatus::Final])->save());
            $winners = [...$this->winnersOf($scores), ...$this->customerWinner($month)];
            $this->budget->keep($month);
            $closing->update(['closed_at' => now()]);
            $closing->recordAudit(AuditAction::MonthClosingClose, after: $closing->auditSnapshot());
            $this->announce($closing, $winners);

            return true;
        });
    }

    /**
     * One for each group in which anybody has a score.
     *
     * @param  Collection<int, MonthlyScore>  $scores
     * @return list<MonthWinner>
     */
    private function winnersOf(Collection $scores): array
    {
        return array_values($scores
            ->whereNotNull('comparison_group_id')
            ->whereNotNull('total')
            ->unique('comparison_group_id')
            ->map(fn (MonthlyScore $score): MonthWinner => MonthWinner::query()->create([
                'kind' => MonthWinnerKind::Employee,
                ...$score->only(['month', 'comparison_group_id', 'comparison_group_name']),
            ]))
            ->all());
    }

    /**
     * @return list<MonthWinner> Empty when no customer received anything.
     */
    private function customerWinner(string $month): array
    {
        $scores = $this->customers->of($month);
        array_walk($scores, fn (MonthlyCustomerScore $score) => $score->save());

        return $scores === [] ? [] : [MonthWinner::query()->create(['kind' => MonthWinnerKind::Customer, 'month' => $month])];
    }

    /**
     * @param  list<MonthWinner>  $winners
     */
    private function announce(MonthClosing $closing, array $winners): void
    {
        Notification::send(
            User::role(SystemRole::Accounting->value)->whereNull('deactivated_at')->get(),
            (new UserNotification(NotificationType::DeductionsFinal, $closing->month, $closing->id))->afterCommit(),
        );

        if ($winners !== []) {
            Notification::send(
                User::permission(MonthWinner::APPROVE)->whereNull('deactivated_at')->get(),
                // One for the month: its page has all of them.
                (new UserNotification(NotificationType::EmployeeOfMonthReady, $closing->month, $winners[0]->id))->afterCommit(),
            );
        }
    }
}
