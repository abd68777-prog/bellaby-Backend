<?php

namespace App\Models;

use App\Enums\Department;
use App\Enums\PlanMetric;
use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\PeriodicReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * What the head of a department, or a supervisor, reports of a period. Written
 * by `App\Actions\SavePeriodicReport`.
 *
 * `content` is what the author writes. The figures beside it are worked out
 * until it is sent, and then kept in a version.
 *
 * @phpstan-type Rating array{quality?: ?string, productivity?: ?string, overall?: ?string}
 * @phpstan-type Content array{
 *     summary?: ?string,
 *     achievements?: ?string,
 *     failure_reasons?: array<string, ?string>,
 *     overdue_work?: array<string, array{reason?: ?string, action?: ?string, new_due?: ?string}>,
 *     risks?: list<array{text: ?string, probability: ?string, impact: ?string}>,
 *     needs_from_management?: ?string,
 *     needs_from_departments?: list<array{to_department: ?string, description: ?string, due_date: ?string, request_id: ?int}>,
 *     cooperation?: ?string,
 *     team_evaluation?: array<int, Rating>,
 *     head_evaluation?: array{overall?: ?string, score_100?: ?int},
 *     next_period_plan?: list<array{title: ?string, responsible_id: ?int, due_date: ?string}>,
 *     changed_targets?: array<int, string>,
 *     added_targets?: list<array<string, mixed>>,
 * }
 *
 * @property int $id
 * @property int $template_version
 * @property Department $department
 * @property ?int $supervisor_id Whose own report it is. Null for the department's.
 * @property int $author_id
 * @property ReportKind $kind
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property ?string $mandatory_key
 * @property ReportStatus $status
 * @property CarbonImmutable $status_changed_at
 * @property ?int $status_changed_by
 * @property ?CarbonImmutable $deadline_at Its last second.
 * @property bool $counts_in_scores
 * @property ?CarbonImmutable $first_submitted_at
 * @property ?int $first_submitted_by
 * @property ?int $current_version
 * @property Content $content
 * @property User $author
 * @property ?User $statusChanger
 * @property Collection<int, PeriodicReportVersion> $versions
 * @property ?PeriodicReportVersion $latestVersion
 */
#[Fillable([
    'department', 'supervisor_id', 'author_id', 'kind', 'period_start', 'period_end', 'mandatory_key', 'status', 'status_changed_at', 'status_changed_by',
    'deadline_at', 'counts_in_scores', 'first_submitted_at', 'first_submitted_by', 'current_version', 'content',
])]
class PeriodicReport extends Model
{
    use Auditable;
    use ForbidsDeletion;

    /** @use HasFactory<PeriodicReportFactory> */
    use HasFactory;

    public const string WRITE = 'periodic_reports.create';

    public const string REVIEW = 'periodic_reports.review';

    public const string DECIDE = 'periodic_reports.decide';

    /**
     * Those the author may still change.
     */
    public const array EDITABLE = [ReportStatus::Draft, ReportStatus::Returned];

    /**
     * What `App\Http\Resources\PeriodicReportResource` reads.
     */
    public const array RELATIONS = ['author', 'latestVersion.reviewer', 'latestVersion.decider', 'latestVersion.onBehalfOf'];

    /** @var array<string, mixed> */
    protected $attributes = ['template_version' => 1, 'counts_in_scores' => true, 'content' => '{}'];

    public function isMandatory(): bool
    {
        return $this->mandatory_key !== null;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    /**
     * Whether its targets become the department's plan for the month after.
     */
    public function setsPlan(): bool
    {
        return $this->kind === ReportKind::Monthly && $this->hasTargets();
    }

    /**
     * Whether its department plans in numbers. Only its head answers for them.
     */
    public function hasTargets(): bool
    {
        return $this->supervisor_id === null && PlanMetric::of($this->department) !== [];
    }

    /**
     * The month its period begins in, as Y-m.
     */
    public function month(): string
    {
        return $this->period_start->format('Y-m');
    }

    /**
     * What a notification and the inbox call it.
     */
    public function title(): string
    {
        $period = match ($this->kind) {
            ReportKind::Monthly => $this->month(),
            ReportKind::Annual => $this->period_start->format('Y'),
            default => $this->period_start->toDateString().' – '.$this->period_end->toDateString(),
        };

        return "{$this->department->label()} · {$this->kind->label()} · {$period}";
    }

    /**
     * An author sees their own reports. Whoever reviews or decides sees all.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if (! self::areAllSeenBy($viewer)) {
            $query->where('periodic_reports.author_id', $viewer->id);
        }
    }

    public static function areAllSeenBy(User $viewer): bool
    {
        return $viewer->canAny([self::REVIEW, self::DECIDE]);
    }

    /**
     * The reports of the same department, or of the same supervisor wherever
     * they were.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAlongside(Builder $query, self $report): void
    {
        $query->ownedBy($report->department, $report->supervisor_id);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOwnedBy(Builder $query, Department $department, ?int $supervisorId): void
    {
        $query
            ->where('periodic_reports.supervisor_id', $supervisorId)
            ->when($supervisorId === null, fn (Builder $reports) => $reports->where('periodic_reports.department', $department));
    }

    /**
     * Those that wait for the user's decision: a delegate may not decide on
     * what is of their own department.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingDecisionOf(Builder $query, User $user): void
    {
        $query
            ->where('periodic_reports.status', ReportStatus::Reviewed)
            ->unless($user->holdsPermissionTo(self::DECIDE), fn (Builder $reports) => $reports
                ->where('periodic_reports.author_id', '!=', $user->id)
                ->when($user->department !== null, fn (Builder $reports) => $reports->where('periodic_reports.department', '!=', $user->department)));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function statusChanger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by');
    }

    /**
     * @return HasMany<PeriodicReportVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(PeriodicReportVersion::class)->orderBy('version');
    }

    /**
     * @return HasOne<PeriodicReportVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(PeriodicReportVersion::class)->ofMany('version', 'max');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        $version = $this->latestVersion()->first();

        return [
            ...$this->only(['department', 'author_id', 'kind', 'status', 'deadline_at', 'current_version', 'content']),
            'period_start' => $this->period_start->toDateString(),
            'period_end' => $this->period_end->toDateString(),
            ...$version?->only(['is_complete', 'needs_verification', 'review_notes', 'decision', 'decision_notes', 'required_action', 'admin_decision']) ?? [],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'department' => Department::class,
            'supervisor_id' => 'integer',
            'author_id' => 'integer',
            'kind' => ReportKind::class,
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'status' => ReportStatus::class,
            'status_changed_at' => 'immutable_datetime',
            'deadline_at' => 'immutable_datetime',
            'counts_in_scores' => 'boolean',
            'first_submitted_at' => 'immutable_datetime',
            'content' => 'array',
        ];
    }
}
