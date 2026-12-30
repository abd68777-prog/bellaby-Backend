<?php

namespace App\Http\Requests\PeriodicReports;

use App\Enums\Department;
use App\Enums\RatingScale;
use App\Models\PeriodicReport;
use App\Models\User;
use App\Support\Plans\PlanTargetRules;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A report is written little by little: a line may be left unfinished until it
 * is sent.
 */
class UpdatePeriodicReportRequest extends FormRequest
{
    private const array LEVELS = ['LOW', 'MEDIUM', 'HIGH'];

    private ?PeriodicReport $report = null;

    public function authorize(#[CurrentUser] User $user): bool
    {
        return $this->report()->author_id === $user->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:10000'];
        $line = ['nullable', 'string', 'max:2000'];
        $list = ['list', 'max:200'];
        $rating = ['nullable', Rule::enum(RatingScale::class)];

        return [
            'executive_summary' => ['array'],
            'executive_summary.summary' => $text,
            'executive_summary.achievements' => $text,
            'executive_summary.failure_reasons' => $list,
            'executive_summary.failure_reasons.*.index' => ['required_without:executive_summary.failure_reasons.*.row_id', 'integer', 'min:0'],
            'executive_summary.failure_reasons.*.row_id' => ['nullable', 'integer'],
            'executive_summary.failure_reasons.*.reason' => $line,
            'overdue_work' => ['list', 'max:1000'],
            'overdue_work.*.kind' => ['required', Rule::in(['TASK', 'DEPARTMENT_REQUEST'])],
            'overdue_work.*.ref_id' => ['required', 'integer'],
            'overdue_work.*.reason' => $line,
            'overdue_work.*.action' => $line,
            'overdue_work.*.new_due' => ['nullable', 'date_format:Y-m-d'],
            'problems' => $list,
            'problems.*.id' => ['nullable', 'integer', 'distinct'],
            'problems.*.text' => ['required_without:problems.*.id', 'string', 'max:2000'],
            'problems.*.status' => [Rule::in(['OPEN', 'CLOSED'])],
            'risks' => $list,
            'risks.*.text' => $line,
            'risks.*.probability' => ['nullable', Rule::in(self::LEVELS)],
            'risks.*.impact' => ['nullable', Rule::in(self::LEVELS)],
            'needs_from_management' => $text,
            'needs_from_departments' => $list,
            'needs_from_departments.*.request_id' => ['nullable', 'integer', 'distinct'],
            'needs_from_departments.*.to_department' => ['nullable', Rule::enum(Department::class)->except([$this->report()->department])],
            'needs_from_departments.*.description' => $line,
            'needs_from_departments.*.due_date' => ['nullable', 'date_format:Y-m-d'],
            'cooperation' => $text,
            'team_evaluation' => ['nullable', ...$list],
            'team_evaluation.*.user_id' => ['required', 'integer', 'distinct'],
            'team_evaluation.*.quality' => $rating,
            'team_evaluation.*.productivity' => $rating,
            'team_evaluation.*.overall' => $rating,
            'head_evaluation' => ['array'],
            'head_evaluation.overall' => $rating,
            'head_evaluation.score_100' => ['nullable', 'integer', 'min:0', 'max:100'],
            'next_period_plan' => $list,
            'next_period_plan.*.title' => ['nullable', 'string', 'max:200'],
            'next_period_plan.*.responsible_id' => ['nullable', 'integer'],
            'next_period_plan.*.due_date' => ['nullable', 'date_format:Y-m-d'],
            ...$this->targetRules(),
        ];
    }

    /**
     * Its author's, or one the user sees and may not change.
     */
    public function report(): PeriodicReport
    {
        /** @var User $user */
        $user = $this->user();

        return $this->report ??= PeriodicReport::query()->visibleTo($user)->findOrFail((int) $this->route('id'));
    }

    /**
     * Only what was sent, each list in the order it was sent: the validator
     * puts the rows that have the field of its first rule before the rest.
     *
     * @return array<string, mixed>
     */
    public function sections(): array
    {
        return self::inOrder($this->validated());
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function inOrder(array $values): array
    {
        if (! is_string(array_key_first($values))) {
            ksort($values);
        }

        return array_map(fn (mixed $value): mixed => is_array($value) ? self::inOrder($value) : $value, $values);
    }

    /**
     * Only the monthly report of a department that plans in numbers sets them.
     *
     * @return array<string, mixed>
     */
    private function targetRules(): array
    {
        $targets = $this->input('next_period_targets');

        return match (true) {
            ! $this->report()->setsPlan() => ['next_period_targets' => ['prohibited']],
            // The rows added before are taken away.
            blank($targets) => ['next_period_targets' => ['nullable', 'array']],
            default => PlanTargetRules::for($this->report()->department, $targets, 'next_period_targets'),
        };
    }
}
