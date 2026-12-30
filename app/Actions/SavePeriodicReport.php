<?php

namespace App\Actions;

use App\Auth\Deciders;
use App\Enums\AuditAction;
use App\Enums\Department;
use App\Enums\DeptRequestStatus;
use App\Enums\ErrorCode;
use App\Enums\ExecReportDecision;
use App\Enums\NotificationType;
use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Exceptions\ApiException;
use App\Http\Resources\PeriodicReportResource;
use App\Http\Resources\UserRefResource;
use App\Models\DepartmentRequest;
use App\Models\MonthClosing;
use App\Models\MonthlyPlan;
use App\Models\PeriodicReport;
use App\Models\PeriodicReportVersion;
use App\Models\PlanRow;
use App\Models\ReportProblem;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\BusinessCalendar;
use App\Support\PeriodicReports\NextTargets;
use App\Support\PeriodicReports\OverdueWork;
use App\Support\PeriodicReports\ReportAuthors;
use App\Support\PeriodicReports\ReportCompleteness;
use App\Support\PeriodicReports\ReportFigures;
use App\Support\PeriodicReports\ReportSections;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Takes a periodic report from its draft to its approval. What is sent is kept
 * as a version, and only the next version may differ from it. Every step locks
 * the report first, so that two requests cannot both take it.
 *
 * @phpstan-import-type Content from PeriodicReport
 */
final readonly class SavePeriodicReport
{
    /**
     * How long someone has for work that names no day of its own.
     */
    private const int WORK_DAYS_TO_ACT = 3;

    public function __construct(
        private SavePlan $plans,
        private SaveTask $tasks,
        private ReportAuthors $authors,
        private ReportFigures $figures,
        private ReportSections $sections,
        private ReportCompleteness $completeness,
        private NextTargets $nextTargets,
        private OverdueWork $overdue,
        private BusinessCalendar $calendar,
    ) {}

    /**
     * An optional one.
     *
     * @param  array{kind: string, period_start: string, period_end: string}  $data  Validated.
     *
     * @throws ApiException When the user answers for no department or team.
     */
    public function create(User $author, array $data): PeriodicReport
    {
        $ownership = $this->authors->ownershipOf($author) ?? throw new ApiException(ErrorCode::Forbidden);

        return $this->draft([...$ownership, ...$data, 'author_id' => $author->id]);
    }

    /**
     * One that has to be sent, by the end of a work day counted from today.
     * Nothing happens when there is one of the period already.
     */
    public function createMandatory(User $author, Department $department, ?int $supervisorId, ReportKind $kind, CarbonImmutable $periodStart, bool $countsInScores = true): ?PeriodicReport
    {
        // A supervisor's stays theirs when they change departments.
        $key = implode(':', [$supervisorId === null ? $department->value : "supervisor-{$supervisorId}", $kind->value, $periodStart->toDateString()]);

        return DB::transaction(function () use ($author, $department, $supervisorId, $kind, $periodStart, $countsInScores, $key): ?PeriodicReport {
            if (PeriodicReport::query()->where('mandatory_key', $key)->exists()) {
                return null;
            }

            $report = $this->draft([
                'department' => $department,
                'supervisor_id' => $supervisorId,
                'author_id' => $author->id,
                'kind' => $kind,
                'period_start' => $periodStart->toDateString(),
                'period_end' => $kind->lastDayFrom($periodStart)->toDateString(),
                'mandatory_key' => $key,
                'deadline_at' => $this->deadlineFromToday($kind),
                'counts_in_scores' => $countsInScores,
            ]);
            $this->tell($author, NotificationType::PeriodicReportDue, $report);

            return $report;
        });
    }

    /**
     * Gives a report that is not finished to the department's new head, with
     * everything written in it. One that was never sent gets its time anew.
     */
    public function handOver(PeriodicReport $report, User $head): void
    {
        DB::transaction(function () use ($report, $head): void {
            $report = $this->lock($report);

            if (! $report->isEditable() || $report->author_id === $head->id) {
                return;
            }

            $report->audited(AuditAction::PeriodicReportUpdate, fn () => $report->update([
                'author_id' => $head->id,
                'deadline_at' => $report->first_submitted_at === null ? $this->deadlineFromToday($report->kind) : $report->deadline_at,
            ]));
            $this->tell($head, NotificationType::PeriodicReportDue, $report);
        });
    }

    /**
     * Saves the sections that were sent. The rest stay as they are.
     *
     * @param  array<string, mixed>  $sections  Validated: the contract's `PeriodicReportUpdate`.
     *
     * @throws ApiException
     */
    public function update(User $user, PeriodicReport $report, array $sections): PeriodicReport
    {
        return DB::transaction(function () use ($user, $report, $sections): PeriodicReport {
            $report = $this->lock($report);
            $this->ensureWriter($user, $report);

            $report->audited(AuditAction::PeriodicReportUpdate, function () use ($report, $sections): void {
                $this->saveProblems($report, $sections['problems'] ?? []);
                $report->update(['content' => $this->written($report, $sections)]);
            });

            return $report;
        });
    }

    /**
     * Fixes the figures, and asks the other departments for what is needed of
     * them. Monitoring's own report goes straight to the decision.
     *
     * @throws ApiException When it is not declared, or something is missing.
     */
    public function submit(User $user, PeriodicReport $report, bool $isDeclared): PeriodicReport
    {
        return DB::transaction(function () use ($user, $report, $isDeclared): PeriodicReport {
            $report = $this->lock($report);
            $this->ensureWriter($user, $report);

            if (! $isDeclared) {
                throw ApiException::forField(ErrorCode::DeclarationRequired, 'declaration_confirmed');
            }

            $figures = $this->figures->of($report);
            $missing = $this->completeness->missingFrom($report, self::plain($this->sections->of($report, $figures)));

            if ($missing !== []) {
                throw new ApiException(ErrorCode::ValidationFailed, $missing);
            }

            $isReviewed = $report->department !== Department::Monitoring;

            $report->audited(AuditAction::PeriodicReportSubmit, function () use ($user, $report, $figures, $isReviewed): void {
                $content = $report->content;
                $content['needs_from_departments'] = $this->askDepartments($report);
                $report->update([
                    'content' => $content,
                    'status' => $isReviewed ? ReportStatus::Submitted : ReportStatus::Reviewed,
                    'status_changed_at' => now(),
                    'status_changed_by' => $user->id,
                    'first_submitted_at' => $report->first_submitted_at ?? now(),
                    'first_submitted_by' => $report->first_submitted_by ?? $user->id,
                    'current_version' => ($report->current_version ?? 0) + 1,
                ]);
                $this->keepVersion($user, $report, $figures);
            });

            $this->announce($report, ...$isReviewed
                ? [NotificationType::PeriodicReportSubmitted, PeriodicReport::REVIEW]
                : [NotificationType::PeriodicReportReviewed, PeriodicReport::DECIDE]);

            return $report;
        });
    }

    /**
     * @param  array{is_complete: bool, needs_verification: bool, notes?: ?string}  $data  Validated.
     *
     * @throws ApiException
     */
    public function review(User $user, PeriodicReport $report, array $data): PeriodicReport
    {
        return DB::transaction(function () use ($user, $report, $data): PeriodicReport {
            $report = $this->lock($report);
            $this->ensureStatus($report, [ReportStatus::Submitted]);

            $report->audited(AuditAction::PeriodicReportReview, function () use ($user, $report, $data): void {
                $this->versionOf($report)->update([
                    'is_complete' => $data['is_complete'],
                    'needs_verification' => $data['needs_verification'],
                    'review_notes' => $data['notes'] ?? null,
                    'reviewed_by' => $user->id,
                    'reviewed_at' => now(),
                ]);
                $this->moveTo(ReportStatus::Reviewed, $user, $report);
            });

            $this->announce($report, NotificationType::PeriodicReportReviewed, PeriodicReport::DECIDE);

            return $report;
        });
    }

    /**
     * Approving gives out the work planned, and makes the plan of the month
     * after from the targets. Otherwise the author sends it again.
     *
     * @param  array{decision: string, notes?: ?string, required_action?: ?string, required_action_due?: ?string, admin_decision?: ?string}  $data  Validated.
     *
     * @throws ApiException When it was decided already, does not wait for that, or is of the delegate's own department.
     */
    public function decide(User $user, PeriodicReport $report, array $data): PeriodicReport
    {
        $user->ensureMayDecide(PeriodicReport::DECIDE, $report->author_id, $user->department === $report->department ? $user->id : null);
        $decision = ExecReportDecision::from($data['decision']);

        return DB::transaction(function () use ($user, $report, $data, $decision): PeriodicReport {
            if ($decision->approves() && $report->setsPlan()) {
                // The scores of a month read its plan: not while it is being closed.
                MonthClosing::lock($this->monthAfter($report));
            }

            $report = $this->lock($report);

            if ($report->status !== ReportStatus::Reviewed) {
                $this->refuseToDecide($report);
            }

            $onBehalfOf = $user->actingOnBehalfOf(PeriodicReport::DECIDE);
            $version = $this->versionOf($report);

            $report->audited(AuditAction::PeriodicReportDecide, function () use ($user, $report, $version, $data, $decision, $onBehalfOf): void {
                $version->update([
                    'decision' => $decision,
                    'decision_notes' => $data['notes'] ?? null,
                    'required_action' => $data['required_action'] ?? null,
                    'required_action_due' => $data['required_action_due'] ?? null,
                    'admin_decision' => $data['admin_decision'] ?? null,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'on_behalf_of_id' => $onBehalfOf?->id,
                ]);
                $this->moveTo($decision->approves() ? ReportStatus::Approved : ReportStatus::Returned, $user, $report);
            }, $onBehalfOf);

            if ($decision->approves()) {
                $this->carryOut($report, $version, $user, $onBehalfOf);
            }

            $this->tell($report->author, NotificationType::PeriodicReportDecided, $report);

            return $report;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function draft(array $attributes): PeriodicReport
    {
        return DB::transaction(function () use ($attributes): PeriodicReport {
            $report = PeriodicReport::query()->create([...$attributes, 'status' => ReportStatus::Draft, 'status_changed_at' => now(), 'status_changed_by' => null]);
            $report->recordAudit(AuditAction::PeriodicReportCreate, after: $report->auditSnapshot());

            return $report;
        });
    }

    /**
     * The content with what was sent in its place.
     *
     * @param  array<string, mixed>  $sections
     * @return Content
     */
    private function written(PeriodicReport $report, array $sections): array
    {
        $content = [
            ...$report->content,
            ...Arr::only($sections['executive_summary'] ?? [], ['summary', 'achievements']),
            ...Arr::only($sections, ['needs_from_management', 'cooperation']),
        ];

        if (($sections['executive_summary']['failure_reasons'] ?? []) !== []) {
            $content['failure_reasons'] = [...$content['failure_reasons'] ?? [], ...$this->failureReasons($report, $sections['executive_summary']['failure_reasons'])];
        }

        if (isset($sections['overdue_work'])) {
            $content['overdue_work'] = $this->overdueWork($report, $sections['overdue_work']);
        }

        if (isset($sections['risks'])) {
            $content['risks'] = array_map(fn (array $risk): array => $this->filled($risk, ['text', 'probability', 'impact']), $sections['risks']);
        }

        if (isset($sections['needs_from_departments'])) {
            $content['needs_from_departments'] = $this->needs($report, $sections['needs_from_departments']);
        }

        if (isset($sections['team_evaluation'])) {
            $content['team_evaluation'] = $this->ratings($report, $sections['team_evaluation']);
        }

        if (isset($sections['head_evaluation'])) {
            $content['head_evaluation'] = [...$content['head_evaluation'] ?? [], ...$sections['head_evaluation']];
        }

        if (isset($sections['next_period_plan'])) {
            $content['next_period_plan'] = $this->plannedWork($report, $sections['next_period_plan']);
        }

        if (array_key_exists('next_period_targets', $sections)) {
            $content = [...$content, ...$this->nextTargets->keep($report, $sections['next_period_targets'] ?? [])];
        }

        return $content;
    }

    /**
     * By what each row counts, which outlasts its place in the list.
     *
     * @param  array<int, array{index?: int, row_id?: ?int, reason?: ?string}>  $reasons
     * @return array<string, ?string>
     */
    private function failureReasons(PeriodicReport $report, array $reasons): array
    {
        $rows = array_column($this->sections->shortfalls($this->figures->targets($report)), 'row');
        $byId = array_column(array_map(fn (PlanRow $row): array => ['id' => $row->id, 'row' => $row], $rows), 'row', 'id');
        $kept = [];

        foreach ($reasons as $index => $reason) {
            [$key, $row] = isset($reason['row_id'])
                ? ['row_id', $byId[(int) $reason['row_id']] ?? null]
                : ['index', $rows[(int) ($reason['index'] ?? -1)] ?? null];

            if ($row === null) {
                $this->refuse("executive_summary.failure_reasons.{$index}.{$key}", __('validation.report_target_met'));
            }

            $kept[$row->identity()] = $reason['reason'] ?? null;
        }

        return $kept;
    }

    /**
     * A row that was finished while the report was being written is left out.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, array<string, ?string>>
     */
    private function overdueWork(PeriodicReport $report, array $rows): array
    {
        $kept = $report->content['overdue_work'] ?? [];
        $overdue = $this->overdue->of($report);

        foreach ($rows as $row) {
            $key = OverdueWork::key($row['kind'], (int) $row['ref_id']);

            if (isset($overdue[$key])) {
                $kept[$key] = [...$kept[$key] ?? [], ...Arr::only($row, ['reason', 'action', 'new_due'])];
            }
        }

        return $kept;
    }

    /**
     * Someone who left the team meanwhile is left out.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, ?string>>
     */
    private function ratings(PeriodicReport $report, array $rows): array
    {
        $kept = $report->content['team_evaluation'] ?? [];
        $team = $this->authors->team($report)->pluck('id')->all();

        foreach ($rows as $row) {
            if (in_array((int) $row['user_id'], $team, true)) {
                $kept[(int) $row['user_id']] = [...$kept[(int) $row['user_id']] ?? [], ...Arr::only($row, ['quality', 'productivity', 'overall'])];
            }
        }

        return $kept;
    }

    /**
     * What was asked of a department already stays as it was asked, whether it
     * is sent back or not.
     *
     * @param  array<int, array<string, mixed>>  $needs
     * @return list<array{to_department: ?string, description: ?string, due_date: ?string, request_id: ?int}>
     *
     * @throws ApiException When one of those was changed.
     */
    private function needs(PeriodicReport $report, array $needs): array
    {
        $asked = array_values(array_filter($report->content['needs_from_departments'] ?? [], fn (array $need): bool => $need['request_id'] !== null));
        $byId = array_column($asked, null, 'request_id');
        $added = [];

        foreach ($needs as $index => $need) {
            $line = $this->filled($need, ['to_department', 'description', 'due_date']);
            $id = $need['request_id'] ?? null;

            if ($id !== null && Arr::except($byId[(int) $id] ?? [], 'request_id') != $line) {
                $this->refuse("needs_from_departments.{$index}", __('validation.report_need_sent'));
            }

            if ($id === null && ! in_array($line, array_map(fn (array $sent): array => Arr::except($sent, 'request_id'), $asked), false)) {
                $added[] = [...$line, 'request_id' => null];
            }
        }

        return [...$asked, ...$added];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array{title: ?string, responsible_id: ?int, due_date: ?string}>
     *
     * @throws ApiException When someone else's people are given work.
     */
    private function plannedWork(PeriodicReport $report, array $items): array
    {
        $members = $this->authors->members($report)->whereNull('deactivated_at')->pluck('id')->all();
        $planned = [];

        foreach ($items as $index => $item) {
            $responsible = isset($item['responsible_id']) ? (int) $item['responsible_id'] : null;

            if ($responsible !== null && ! in_array($responsible, $members, true)) {
                throw ApiException::forField(ErrorCode::PlanResponsibleOutsideDepartment, "next_period_plan.{$index}.responsible_id");
            }

            $planned[] = ['title' => $item['title'] ?? null, 'responsible_id' => $responsible, 'due_date' => $item['due_date'] ?? null];
        }

        return $planned;
    }

    /**
     * One that is not sent stays: a problem leaves only by being closed.
     *
     * @param  array<int, array{id?: ?int, text?: string, status?: string}>  $problems
     *
     * @throws ApiException When one is not of this report.
     */
    private function saveProblems(PeriodicReport $report, array $problems): void
    {
        $known = ReportProblem::query()->of($report)->lockForUpdate()->get()->keyBy('id');

        foreach ($problems as $index => $sent) {
            $problem = isset($sent['id'])
                ? $known->get((int) $sent['id']) ?? $this->refuse("problems.{$index}.id", __('validation.exists', ['attribute' => __('validation.attributes')['problems.*.id']]))
                : new ReportProblem(['origin_report_id' => $report->id]);
            $isClosed = isset($sent['status']) ? $sent['status'] === 'CLOSED' : $problem->closed_in_report_id !== null;

            $problem->fill([
                'text' => $sent['text'] ?? $problem->text,
                'closed_in_report_id' => $isClosed ? $problem->closed_in_report_id ?? $report->id : null,
            ])->save();
        }
    }

    /**
     * @return list<array{to_department: ?string, description: ?string, due_date: ?string, request_id: ?int}>
     */
    private function askDepartments(PeriodicReport $report): array
    {
        $needs = $report->content['needs_from_departments'] ?? [];

        foreach ($needs as $index => $need) {
            if ($need['request_id'] !== null) {
                continue;
            }

            $request = DepartmentRequest::query()->create([
                'from_department' => $report->department,
                'to_department' => $need['to_department'],
                'source_report_id' => $report->id,
                'description' => $need['description'],
                'due_date' => $need['due_date'],
                'status' => DeptRequestStatus::Open,
            ]);
            $needs[$index]['request_id'] = $request->id;
            $this->authors->headOf($request->to_department)
                ?->notify((new UserNotification(NotificationType::DepartmentRequestNew, "{$report->department->label()}: {$request->description}", $request->id))->afterCommit());
        }

        return $needs;
    }

    /**
     * The whole report as it is at this moment.
     *
     * @param  array{targets: list<array{row_id: int, target: float, actual: int|float|null}>, team: array<int, array{tasks: array{int, int}, commitment: array{int, int}}>, system_score: ?float}  $figures
     */
    private function keepVersion(User $user, PeriodicReport $report, array $figures): void
    {
        $version = new PeriodicReportVersion([
            'periodic_report_id' => $report->id,
            'version' => $report->current_version,
            'figures' => $figures,
            'submitted_by' => $user->id,
            'submitted_at' => $report->status_changed_at,
        ]);
        $snapshot = new PeriodicReportResource($report->setRelation('latestVersion', $version)->load('author'), $this->sections->of($report, $figures));
        $version->fill(['snapshot' => self::plain($snapshot->resolve())])->save();
        $report->unsetRelation('latestVersion');
    }

    /**
     * What an approval sets going, by what was sent and approved.
     */
    private function carryOut(PeriodicReport $report, PeriodicReportVersion $version, User $user, ?User $onBehalfOf): void
    {
        $executive = $onBehalfOf ?? $user;
        $head = $this->authors->currentOf($report) ?? $report->author;
        $members = $this->authors->members($report)->whereNull('deactivated_at')->get()->keyBy('id');
        /** @var CarbonImmutable $approvedAt */
        $approvedAt = $version->decided_at;
        $soonest = $this->endOfWorkDay(CarbonImmutable::parse($this->calendar->dateOf($approvedAt))->addDay(), self::WORK_DAYS_TO_ACT);

        foreach ($version->snapshot['next_period_plan'] as $item) {
            $dueAt = $this->calendar->endOfDay($item['due_date'])->subSecond();
            // Nobody approves their own work, and nobody is left without it.
            $assignee = $members[$item['responsible_id']] ?? $head;
            $this->tasks->createFromReport($report, $assignee->is($head) ? $executive : $head, $assignee, $item['title'], $dueAt->isPast() ? $soonest : $dueAt);
        }

        if ($version->decision === ExecReportDecision::ApproveWithFollowUp) {
            $dueAt = $version->required_action_due === null ? $soonest : $this->calendar->endOfDay($version->required_action_due->toDateString())->subSecond();
            $this->tasks->createFromReport($report, $executive, $head, "متابعة تقرير: {$report->title()}", $dueAt, (string) $version->required_action);
        }

        if ($report->setsPlan() && MonthlyPlan::findFor($report->department, $this->monthAfter($report)) === null) {
            $targets = array_values(array_filter($version->snapshot['next_period_targets'], fn (array $target): bool => $target['target'] > 0));
            $this->plans->create(
                $report->department,
                $this->monthAfter($report),
                array_map(fn (array $target): array => Arr::only($target, ['type', 'metric', 'target', ...PlanRow::DIMENSIONS]), $targets),
                $user,
                $approvedAt,
                $report->id,
                $onBehalfOf,
            );
        }
    }

    private function monthAfter(PeriodicReport $report): string
    {
        return $report->period_start->addMonth()->format('Y-m');
    }

    /**
     * The last second of its last day, whatever hour today it is.
     */
    private function deadlineFromToday(ReportKind $kind): ?CarbonImmutable
    {
        $days = $kind->workDaysToSubmit();

        return $days === null ? null : $this->endOfWorkDay(CarbonImmutable::parse($this->calendar->today()), $days);
    }

    private function endOfWorkDay(CarbonImmutable $from, int $days): CarbonImmutable
    {
        return $this->calendar->endOfDay($this->calendar->nthWorkDayFrom($from->toDateString(), $days))->subSecond();
    }

    private function lock(PeriodicReport $report): PeriodicReport
    {
        return PeriodicReport::query()->lockForUpdate()->findOrFail($report->id);
    }

    private function versionOf(PeriodicReport $report): PeriodicReportVersion
    {
        return $report->latestVersion()->sole();
    }

    private function moveTo(ReportStatus $status, User $user, PeriodicReport $report): void
    {
        $report->update(['status' => $status, 'status_changed_at' => now(), 'status_changed_by' => $user->id]);
    }

    /**
     * @throws ApiException
     */
    private function ensureWriter(User $user, PeriodicReport $report): void
    {
        if ($report->author_id !== $user->id) {
            throw new ApiException(ErrorCode::Forbidden);
        }

        $this->ensureStatus($report, PeriodicReport::EDITABLE);
    }

    /**
     * @param  list<ReportStatus>  $allowed
     *
     * @throws ApiException
     */
    private function ensureStatus(PeriodicReport $report, array $allowed): void
    {
        if (! in_array($report->status, $allowed, true)) {
            throw new ApiException(ErrorCode::InvalidStatus);
        }
    }

    /**
     * Decided by someone else first, or not at that step.
     *
     * @throws ApiException
     */
    private function refuseToDecide(PeriodicReport $report): never
    {
        $version = $report->latestVersion()->first();

        if ($version?->decider !== null) {
            throw new ApiException(ErrorCode::AlreadyDecided, details: [
                'current_status' => $report->status,
                'decided_by' => new UserRefResource($version->decider),
                'decided_at' => $version->decided_at,
                'reason' => $version->decision_notes,
                'on_behalf_of' => $version->onBehalfOf === null ? null : new UserRefResource($version->onBehalfOf),
            ]);
        }

        throw new ApiException(ErrorCode::InvalidStatus, details: [
            'current_status' => $report->status,
            'changed_by' => $report->statusChanger === null ? null : new UserRefResource($report->statusChanger),
            'changed_at' => $report->status_changed_at->toIso8601ZuluString(),
        ]);
    }

    private function announce(PeriodicReport $report, NotificationType $type, string $permission): void
    {
        $recipients = Deciders::of($permission)
            // A delegate of the same department may not decide on it.
            ->reject(fn (User $user): bool => $user->id === $report->author_id || ($user->department === $report->department && ! $user->holdsPermissionTo($permission)));

        Notification::send($recipients, (new UserNotification($type, $report->title(), $report->id))->afterCommit());
    }

    private function tell(User $user, NotificationType $type, PeriodicReport $report): void
    {
        if (! $user->isDeactivated()) {
            $user->notify((new UserNotification($type, $report->title(), $report->id))->afterCommit());
        }
    }

    /**
     * @template TKey of string
     *
     * @param  array<string, mixed>  $row
     * @param  list<TKey>  $fields
     * @return array<TKey, mixed>
     */
    private function filled(array $row, array $fields): array
    {
        return array_combine($fields, array_map(fn (string $field): mixed => $row[$field] ?? null, $fields));
    }

    /**
     * Resources, enums and all as they are sent.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function plain(array $values): array
    {
        return json_decode(json_encode($values, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @throws ApiException
     */
    private function refuse(string $field, string $message): never
    {
        throw ApiException::forField(ErrorCode::ValidationFailed, $field, $message);
    }
}
