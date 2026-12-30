<?php

namespace App\Jobs;

use App\Actions\SavePeriodicReport;
use App\Enums\Department;
use App\Enums\ReportKind;
use App\Models\PeriodicReport;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\PeriodicReports\ReportAuthors;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Opens the drafts of the mandatory reports once their period is over, and
 * hands those not finished to whoever heads the department now. Running it
 * again changes nothing.
 */
class PreparePeriodicReports implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function handle(ReportAuthors $authors, SavePeriodicReport $reports, BusinessCalendar $calendar): void
    {
        $today = CarbonImmutable::parse($calendar->today());

        foreach (Department::cases() as $department) {
            $head = $authors->headOf($department);

            if ($head !== null) {
                $this->handOver($department, $head, $reports);
                $this->prepare($head, $department, null, $today, $reports, $calendar);
            }
        }

        foreach ($authors->supervisors()->get() as $supervisor) {
            /** @var Department $department Those without one are not among them. */
            $department = $supervisor->department;
            $this->prepare($supervisor, $department, $supervisor->id, $today, $reports, $calendar);
        }
    }

    private function handOver(Department $department, User $head, SavePeriodicReport $reports): void
    {
        PeriodicReport::query()
            ->whereNotNull('mandatory_key')
            ->where('department', $department)
            ->whereNull('supervisor_id')
            ->whereIn('status', PeriodicReport::EDITABLE)
            ->where('author_id', '!=', $head->id)
            ->get()
            ->each(fn (PeriodicReport $report) => $reports->handOver($report, $head));
    }

    private function prepare(User $author, Department $department, ?int $supervisorId, CarbonImmutable $today, SavePeriodicReport $reports, BusinessCalendar $calendar): void
    {
        $monthly = PeriodicReport::query()->ownedBy($department, $supervisorId)->where('kind', ReportKind::Monthly);
        // A department's first is of a month it did not work by the system: it
        // is there to set the targets of this one.
        $isFirst = $supervisorId === null && (clone $monthly)->doesntExist();
        // Otherwise nobody reports of a time before they were here.
        $wasHere = fn (ReportKind $kind): bool => $author->created_at < $calendar->endOfDay($kind->lastDayFrom($kind->lastPeriodStart($today))->toDateString());

        if ($isFirst || $wasHere(ReportKind::Monthly)) {
            $reports->createMandatory($author, $department, $supervisorId, ReportKind::Monthly, ReportKind::Monthly->lastPeriodStart($today), countsInScores: ! $isFirst);
        }

        foreach ([ReportKind::Quarterly, ReportKind::Annual] as $kind) {
            $start = $kind->lastPeriodStart($today);
            $hasMonths = (clone $monthly)
                ->where('counts_in_scores', true)
                ->whereBetween('period_start', [$start->toDateString(), $kind->lastDayFrom($start)->toDateString()])
                ->exists();

            if ($hasMonths && $wasHere($kind)) {
                $reports->createMandatory($author, $department, $supervisorId, $kind, $start);
            }
        }
    }
}
