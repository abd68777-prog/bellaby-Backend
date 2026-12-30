<?php

namespace App\Support\Dashboards;

use App\Enums\TaskStatus;
use App\Enums\TaskSubmissionDecision;
use App\Models\ComparisonGroupSet;
use App\Models\Task;
use App\Models\User;
use App\Support\BusinessCalendar;

/**
 * How much of the tasks due in a month each employee completed. A task counts
 * for whoever has it now.
 */
final readonly class TaskCompletion
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * Those who had any task due, by name.
     *
     * @return list<array{user: array{id: int, name: string}, approved: int, due: int, completion_pct: float, on_time_pct: float}>
     */
    public function byEmployee(string $month): array
    {
        $tasks = Task::query()
            ->where('tasks.due_at', '>=', $this->calendar->startOfMonth($month))
            ->where('tasks.due_at', '<', $this->calendar->endOfMonth($month))
            ->leftJoin('task_submissions as accepted', fn ($join) => $join
                ->on('accepted.task_id', 'tasks.id')
                ->where('accepted.decision', TaskSubmissionDecision::Accepted->value))
            ->groupBy('tasks.assignee_id')
            ->toBase()
            ->selectRaw('tasks.assignee_id, COUNT(*) AS due, SUM(tasks.status = ?) AS approved, COALESCE(SUM(accepted.submitted_at <= tasks.due_at), 0) AS on_time', [TaskStatus::Approved->value])
            ->get()
            ->keyBy('assignee_id');

        return array_values(User::query()->findMany($tasks->keys(), ['id', 'name'])->sortBy(['name', 'id'])
            ->map(function (User $user) use ($tasks): array {
                $counts = $tasks[$user->id];

                return [
                    'user' => ['id' => $user->id, 'name' => $user->name],
                    'approved' => (int) $counts->approved,
                    'due' => (int) $counts->due,
                    'completion_pct' => Percentage::of((int) $counts->approved, (int) $counts->due),
                    'on_time_pct' => Percentage::of((int) $counts->on_time, (int) $counts->due),
                ];
            })
            ->all());
    }

    /**
     * Who completed the least in each comparison group of the month, all of
     * them when several did.
     *
     * @param  list<array{user: array{id: int, name: string}, approved: int, due: int, completion_pct: float, on_time_pct: float}>  $rows  From `byEmployee`.
     * @return list<array{group: array{id: int, name: string}, user: array{id: int, name: string}, completion_pct: float}>
     */
    public function lowestByGroup(array $rows, string $month): array
    {
        $groups = ComparisonGroupSet::inForce($month);

        if ($groups === null || $rows === []) {
            return [];
        }

        $users = User::query()->with('roles')->findMany(array_column(array_column($rows, 'user'), 'id'))->keyBy('id');
        $byGroup = collect($rows)->groupBy(fn (array $row): int => $groups->groupOf($users[$row['user']['id']])->id ?? 0);
        $lowest = [];

        foreach ($groups->versions as $group) {
            $members = $byGroup->get($group->id, collect());

            foreach ($members->where('completion_pct', $members->min('completion_pct')) as $row) {
                $lowest[] = [
                    'group' => ['id' => $group->comparison_group_id, 'name' => $group->name],
                    'user' => $row['user'],
                    'completion_pct' => $row['completion_pct'],
                ];
            }
        }

        return $lowest;
    }
}
