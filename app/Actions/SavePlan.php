<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\Department;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Enums\PlanVersionStatus;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Delegation;
use App\Models\MonthClosing;
use App\Models\MonthlyPlan;
use App\Models\PlanRow;
use App\Models\PlanTarget;
use App\Models\PlanVersion;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\BusinessCalendar;
use App\Support\Plans\PlanTargetRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Makes the plan of an approved monthly report, asks to revise one, and decides
 * on that. No version is ever changed: a revision becomes the next one.
 *
 * @phpstan-type TargetInput array{row_id?: int|string|null, metric?: ?string, type?: ?string, target: int|float|string, ...}
 */
final readonly class SavePlan
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * The first version. Its approval is recorded by the report's.
     *
     * @param  list<TargetInput>  $targets  Of the shape in `PlanTargetRules`, without row ids. Empty for a department without targets in numbers.
     *
     * @throws ApiException When two rows count the same thing.
     */
    public function create(Department $department, string $month, array $targets, User $approver, CarbonImmutable $approvedAt, ?int $sourceReportId = null, ?User $onBehalfOf = null): MonthlyPlan
    {
        return DB::transaction(function () use ($department, $month, $targets, $approver, $approvedAt, $sourceReportId, $onBehalfOf): MonthlyPlan {
            $plan = MonthlyPlan::query()->create(['department' => $department, 'month' => $month, 'source_report_id' => $sourceReportId]);
            $version = PlanVersion::query()->create([
                'monthly_plan_id' => $plan->id,
                'version' => 1,
                'status' => PlanVersionStatus::Approved,
                'decided_by' => $approver->id,
                'decided_at' => $approvedAt,
                'on_behalf_of_id' => $onBehalfOf?->id,
            ]);
            $this->store($version, $this->merge($plan, $targets, []));

            return $plan;
        });
    }

    /**
     * Rows that are not sent stay as they are, and a target of zero removes one.
     *
     * @param  list<TargetInput>  $targets  Of the shape in `PlanTargetRules`.
     *
     * @throws ApiException When the month is over, a revision waits already, or the targets do not fit the plan.
     */
    public function requestRevision(User $user, MonthlyPlan $plan, array $targets, string $reason): PlanVersion
    {
        return DB::transaction(function () use ($user, $plan, $targets, $reason): PlanVersion {
            $plan = MonthlyPlan::query()->lockForUpdate()->findOrFail($plan->id);

            if ($plan->month < $this->calendar->currentMonth()) {
                $this->refuse('month', __('validation.plan_month_over'));
            }

            if ($plan->pendingRevision !== null) {
                throw new ApiException(ErrorCode::RevisionPending);
            }

            /** @var array<int, PlanTarget> $standing */
            $standing = $plan->current->standingTargets->load('row')->keyBy('plan_row_id')->all();
            $revised = $this->merge($plan, $targets, $standing);
            $isChanged = fn (array $line): bool => ! $line['row']->exists || $line['target'] !== $standing[$line['row']->id]->target;

            if (array_filter($revised, $isChanged) === []) {
                $this->refuse('targets', __('validation.plan_unchanged'));
            }

            $revision = PlanVersion::query()->create([
                'monthly_plan_id' => $plan->id,
                'status' => PlanVersionStatus::Pending,
                'reason' => $reason,
                'requested_by' => $user->id,
                'requested_at' => now(),
            ]);
            $this->store($revision, $revised);
            $revision->recordAudit(AuditAction::PlanRevisionCreate, after: $revision->auditSnapshot());

            Notification::send($this->deciders($user), (new UserNotification(NotificationType::PlanRevisionRequested, $revision->title(), $revision->id))->afterCommit());

            return $revision;
        });
    }

    /**
     * A closed month keeps its targets, but what waits can still be rejected.
     *
     * @param  array{decision: string, reason?: ?string}  $data  Validated.
     *
     * @throws ApiException When it was decided already, is a delegate's own, or would change a closed month.
     */
    public function decide(User $user, PlanVersion $revision, array $data): PlanVersion
    {
        $user->ensureMayDecide(PlanVersion::DECIDE, $revision->requested_by);
        $isApproved = $data['decision'] === PlanVersionStatus::Approved->value;

        return DB::transaction(function () use ($user, $revision, $data, $isApproved): PlanVersion {
            $isClosed = $isApproved && MonthClosing::lock($revision->plan->month)->closed_at !== null;
            $plan = MonthlyPlan::query()->lockForUpdate()->findOrFail($revision->monthly_plan_id);
            $revision = PlanVersion::query()->lockForUpdate()->findOrFail($revision->id);

            if ($revision->status !== PlanVersionStatus::Pending) {
                $this->refuseToDecide($revision);
            }

            if ($isClosed) {
                throw new ApiException(ErrorCode::MonthClosed);
            }

            $onBehalfOf = $user->actingOnBehalfOf(PlanVersion::DECIDE);
            $revision->audited(AuditAction::PlanRevisionDecide, fn () => $revision->update([
                'version' => $isApproved ? $plan->current->version + 1 : null,
                'status' => $data['decision'],
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_reason' => $data['reason'] ?? null,
                'on_behalf_of_id' => $onBehalfOf?->id,
            ]), $onBehalfOf);

            Notification::send($this->concerned($revision), (new UserNotification(NotificationType::PlanRevisionDecided, $revision->title(), $revision->id))->afterCommit());

            return $revision;
        });
    }

    /**
     * What was sent, in its order, then the rows that were not.
     *
     * @param  list<TargetInput>  $targets
     * @param  array<int, PlanTarget>  $standing  With their rows, by the row's id.
     * @return list<array{row: PlanRow, target: string}>
     */
    private function merge(MonthlyPlan $plan, array $targets, array $standing): array
    {
        $lines = [];

        foreach ($targets as $index => $input) {
            $field = "targets.{$index}";
            $row = isset($input['row_id']) ? $this->knownRow($input, $standing, $field) : $this->newRow($plan, $input);
            $target = number_format((float) $input['target'], 2, '.', '');

            if (! $row->exists && (float) $target <= 0) {
                $this->refuse("{$field}.target", __('validation.gt.numeric', ['attribute' => __('validation.attributes')['targets.*.target'], 'value' => 0]));
            }

            if (! $row->metric->isMoney() && ! str_ends_with($target, '.00')) {
                $this->refuse("{$field}.target", __('validation.integer', ['attribute' => __('validation.attributes')['targets.*.target']]));
            }

            $lines[] = ['row' => $row, 'target' => $target];
        }

        foreach (array_diff_key($standing, array_flip(array_filter(array_column($targets, 'row_id')))) as $target) {
            $lines[] = ['row' => $target->row, 'target' => $target->target];
        }

        $this->ensureNothingCountsTwice($lines);

        return $lines;
    }

    /**
     * @param  TargetInput  $input
     * @param  array<int, PlanTarget>  $standing
     */
    private function knownRow(array $input, array $standing, string $field): PlanRow
    {
        $row = $standing[(int) $input['row_id']]->row ?? $this->refuse("{$field}.row_id", __('validation.plan_row_unknown'));
        $fixed = ['metric' => $row->metric->value, 'type' => $row->metric->type()->value, ...$row->only(PlanRow::DIMENSIONS)];

        foreach (array_intersect_key($input, $fixed) as $key => $value) {
            // Sent back as they were, or left out.
            if ((string) $value !== (string) $fixed[$key]) {
                $this->refuse("{$field}.{$key}", __('validation.plan_row_fixed'));
            }
        }

        return $row;
    }

    /**
     * @param  TargetInput  $input
     */
    private function newRow(MonthlyPlan $plan, array $input): PlanRow
    {
        return new PlanRow(['monthly_plan_id' => $plan->id, 'metric' => $input['metric'] ?? null, ...array_intersect_key($input, array_flip(PlanRow::DIMENSIONS))]);
    }

    /**
     * The totals add the rows up, so no two may count the same thing: neither
     * twice the same row, nor one of a whole beside one of its parts.
     *
     * @param  list<array{row: PlanRow, target: string}>  $lines
     */
    private function ensureNothingCountsTwice(array $lines): void
    {
        $parts = [];

        // Those the plan has first: a new one is then the one in the way.
        uasort($lines, fn (array $a, array $b): int => $b['row']->exists <=> $a['row']->exists);

        foreach ($lines as $index => ['row' => $row, 'target' => $target]) {
            if ((float) $target <= 0) {
                continue;
            }

            $whole = implode(':', [$row->metric->value, ...$row->only($row->metric->dimensions())]);
            $optional = $row->metric->optionalDimension();
            $part = $optional === null ? null : $row->{$optional};
            $taken = $parts[$whole] ?? [];

            if ($taken !== [] && ($part === null || in_array(null, $taken, true) || in_array($part, $taken, true))) {
                $this->refuse("targets.{$index}", __('validation.plan_rows_overlap'));
            }

            $parts[$whole][] = $part;
        }
    }

    /**
     * @param  list<array{row: PlanRow, target: string}>  $lines
     */
    private function store(PlanVersion $version, array $lines): void
    {
        foreach ($lines as ['row' => $row, 'target' => $target]) {
            if (! $row->exists) {
                $row->save();
            }

            $version->targets()->create(['plan_row_id' => $row->id, 'target' => $target]);
        }
    }

    /**
     * Those whose role approves plans, and whoever stands in for them today.
     *
     * @return Collection<int, User>
     */
    private function deciders(User $requester): Collection
    {
        $approvers = User::permission(PlanVersion::DECIDE)->whereNull('deactivated_at')->get();
        $delegates = User::query()
            ->whereNull('deactivated_at')
            ->whereIn('id', Delegation::query()->current()->whereIn('delegator_id', $approvers->modelKeys())->select('delegate_id'))
            ->get();

        return $approvers->merge($delegates)->reject(fn (User $user): bool => $user->is($requester))->toBase();
    }

    /**
     * The department's head, and whoever asked.
     *
     * @return Collection<int, User>
     */
    private function concerned(PlanVersion $revision): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->where(fn ($either) => $either
                ->whereKey($revision->requested_by)
                ->orWhere(fn ($heads) => $heads->where('department', $revision->plan->department)->where('is_department_head', true)))
            ->get()
            ->toBase();
    }

    private function refuseToDecide(PlanVersion $revision): never
    {
        throw new ApiException(ErrorCode::AlreadyDecided, details: [
            'current_status' => $revision->status,
            'decided_by' => $revision->decider === null ? null : new UserRefResource($revision->decider),
            'decided_at' => $revision->decided_at,
            'reason' => $revision->decision_reason,
            'on_behalf_of' => $revision->onBehalfOf === null ? null : new UserRefResource($revision->onBehalfOf),
        ]);
    }

    private function refuse(string $field, string $message): never
    {
        throw ApiException::forField(ErrorCode::ValidationFailed, $field, $message);
    }
}
