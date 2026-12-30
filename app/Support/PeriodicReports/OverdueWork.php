<?php

namespace App\Support\PeriodicReports;

use App\Http\Resources\UserRefResource;
use App\Models\DepartmentRequest;
use App\Models\PeriodicReport;
use App\Models\Task;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;

/**
 * What was due by the end of a report's period and is still not done: the tasks
 * of those it is about, and what other departments asked of a department.
 */
final readonly class OverdueWork
{
    public function __construct(private ReportAuthors $authors, private BusinessCalendar $calendar) {}

    /**
     * The longest delay first.
     *
     * @return array<string, array<string, mixed>> The figures of the contract's rows, by a key that lasts.
     */
    public function of(PeriodicReport $report): array
    {
        $rows = [];
        $tasks = Task::query()
            ->overdue()
            ->where('due_at', '<', $this->calendar->endOfDay($report->period_end->toDateString()))
            ->whereIn('assignee_id', $this->authors->members($report)->select('id'))
            ->with('assignee')
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();

        foreach ($tasks as $task) {
            $rows[self::key('TASK', $task->id)] = $this->row('TASK', $task->id, $task->title, $task->due_at, new UserRefResource($task->assignee));
        }

        // A supervisor answers for none: a request is the head's.
        $requests = $report->supervisor_id !== null ? [] : DepartmentRequest::query()
            ->open()
            ->where('to_department', $report->department)
            ->where('due_date', '<=', $report->period_end->toDateString())
            ->where('due_date', '<', $this->calendar->today())
            ->with('handler')
            ->orderBy('id')
            ->get();

        foreach ($requests as $request) {
            /** @var CarbonImmutable $dueDate One without a date is never late. */
            $dueDate = $request->due_date;
            $rows[self::key('DEPARTMENT_REQUEST', $request->id)] = $this->row(
                'DEPARTMENT_REQUEST',
                $request->id,
                $request->description,
                $this->calendar->endOfDay($dueDate->toDateString())->subSecond(),
                new UserRefResource($request->handler ?? $report->author),
            );
        }

        uasort($rows, fn (array $a, array $b): int => $b['delay_days'] <=> $a['delay_days']);

        return $rows;
    }

    public static function key(string $kind, int $id): string
    {
        return "{$kind}:{$id}";
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $kind, int $id, string $title, CarbonImmutable $dueAt, UserRefResource $responsible): array
    {
        return [
            'kind' => $kind,
            'ref_id' => $id,
            'title' => $title,
            'responsible' => $responsible,
            'original_due' => $dueAt->toIso8601ZuluString(),
            'delay_days' => (int) CarbonImmutable::parse($this->calendar->dateOf($dueAt))->diffInDays(CarbonImmutable::parse($this->calendar->today())),
        ];
    }
}
