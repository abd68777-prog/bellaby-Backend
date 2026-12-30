<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Department;
use App\Enums\DeptRequestStatus;
use App\Enums\Kpi;
use App\Enums\LegalDocumentVersionKind;
use App\Models\DepartmentRequest;
use App\Models\Dispute;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Dashboards\TaskCompletion;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Collection;

/**
 * The legal files and documents are the same for everyone in the department. What other
 * departments ask is its head's, who alone answers them.
 */
final readonly class LegalKpis implements RoleKpis
{
    public function __construct(private TaskCompletion $tasks, private BusinessCalendar $calendar) {}

    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        $tasks = $this->tasks->counts($period->start, $period->end);
        $requests = $this->requests($period);
        $disputes = $this->disputes($period);
        $renewals = $this->renewals($period);
        $measures = [];

        foreach ($users as $user) {
            $counts = $tasks->get($user->id);
            // One waiting for review says nothing yet, as in `SharedKpis`.
            $due = (int) ($counts->due ?? 0) - (int) ($counts->in_review ?? 0);
            $onTime = (int) ($counts->on_time ?? 0);

            if ($this->answersRequests($user)) {
                $due += $requests['due'];
                $onTime += $requests['on_time'];
            }

            $measures[$user->id] = [
                Kpi::ResponseSpeed->value => Measure::share($onTime, $due),
                Kpi::DisputeHandling->value => $disputes,
                Kpi::DocumentRenewal->value => $renewals,
            ];
        }

        return $measures;
    }

    private function answersRequests(User $user): bool
    {
        return $user->is_department_head && $user->department === Department::Legal;
    }

    /**
     * Those whose day is over in the month. One without a day is never late,
     * and one refused was not taken on.
     *
     * @return array{due: int, on_time: int}
     */
    private function requests(ScoringPeriod $period): array
    {
        $requests = DepartmentRequest::query()
            ->where('to_department', Department::Legal)
            ->where('status', '!=', DeptRequestStatus::Rejected)
            ->whereBetween('due_date', [$period->firstDay, $period->lastFullDay])
            ->get(['id', 'due_date', 'completed_at']);

        return [
            'due' => $requests->count(),
            'on_time' => $requests->filter(fn (DepartmentRequest $request): bool => $request->completed_at !== null
                && $this->calendar->dateOf($request->completed_at) <= $request->due_date?->toDateString())->count(),
        ];
    }

    /**
     * Those closed in the month, out of those that were open in it. One that
     * waited for the executive at its end is not the department's delay.
     */
    private function disputes(ScoringPeriod $period): ?Measure
    {
        $open = Dispute::query()
            ->where('created_at', '<', $period->end)
            ->where(fn ($ended) => $ended->whereNull('closed_at')->orWhere('closed_at', '>=', $period->start))
            ->get(['id', 'recommended_at', 'decided_at', 'closed_at'])
            ->reject(fn (Dispute $dispute): bool => $dispute->recommended_at !== null
                && $dispute->recommended_at < $period->end
                && ($dispute->decided_at === null || $dispute->decided_at >= $period->end));

        return Measure::share(
            $open->filter(fn (Dispute $dispute): bool => $dispute->closed_at !== null && $dispute->closed_at < $period->end)->count(),
            $open->count(),
        );
    }

    /**
     * Those renewed by their last day, out of those whose last day was in the
     * month. One left to expire on purpose does not count, nor one that was
     * over when it was entered.
     */
    private function renewals(ScoringPeriod $period): ?Measure
    {
        $due = 0;
        $renewed = 0;
        $documents = LegalDocument::query()
            ->whereHas('versions', fn ($version) => $version->whereBetween('expires_on', [$period->firstDay, $period->lastFullDay]))
            ->with(['versions' => fn ($versions) => $versions->where('kind', '!=', LegalDocumentVersionKind::Amendment)])
            ->get();

        foreach ($documents as $document) {
            foreach ($document->versions->values() as $index => $version) {
                $lastDay = $version->expires_on?->toDateString();

                if ($lastDay === null || $lastDay < $period->firstDay || $lastDay > $period->lastFullDay || $this->calendar->dateOf($version->created_at) > $lastDay) {
                    continue;
                }

                /** @var ?LegalDocumentVersion $renewal */
                $renewal = $document->versions->values()->get($index + 1);
                $isRenewed = $renewal !== null && $this->calendar->dateOf($renewal->created_at) <= $lastDay;

                if (! $isRenewed && $document->intentionally_expired_at !== null && $this->calendar->dateOf($document->intentionally_expired_at) <= $lastDay) {
                    continue;
                }

                $due++;
                $renewed += (int) $isRenewed;
            }
        }

        return Measure::share($renewed, $due);
    }
}
