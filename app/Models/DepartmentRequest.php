<?php

namespace App\Models;

use App\Enums\Department;
use App\Enums\DeptRequestStatus;
use App\Enums\SystemRole;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\ForbidsDeletion;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Database\Factories\DepartmentRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What one department asks of another in its periodic report. It is made when
 * the report is sent, and handled by `App\Actions\HandleDepartmentRequest`.
 *
 * @property int $id
 * @property Department $from_department
 * @property Department $to_department
 * @property int $source_report_id
 * @property string $description
 * @property ?CarbonImmutable $due_date
 * @property DeptRequestStatus $status
 * @property ?int $handled_by
 * @property ?string $reply What was said when it was accepted or rejected.
 * @property ?string $reject_reason
 * @property ?string $completion_note
 * @property ?CarbonImmutable $decided_at
 * @property ?CarbonImmutable $completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property ?User $handler
 * @property Collection<int, Task> $tasks
 * @property ?int $tasks_count
 */
#[Fillable(['from_department', 'to_department', 'source_report_id', 'description', 'due_date', 'status', 'handled_by', 'reply', 'decided_at', 'completed_at', 'reject_reason', 'completion_note'])]
class DepartmentRequest extends Model
{
    use Auditable;
    use ForbidsDeletion;

    /** @use HasFactory<DepartmentRequestFactory> */
    use HasFactory;

    public const int MAX_REPLY = 1000;

    /**
     * Those the other department still has to do something about.
     */
    private const array UNFINISHED = [DeptRequestStatus::Open, DeptRequestStatus::InProgress];

    public static function areAllSeenBy(User $viewer): bool
    {
        return $viewer->hasRole(SystemRole::Executive);
    }

    /**
     * Whether it is the user's to decide on: the head of the department asked.
     */
    public function isAnsweredBy(User $user): bool
    {
        return $user->is_department_head && $user->department === $this->to_department;
    }

    /**
     * Late from the day after its date. One without a date is never late.
     */
    public function isOverdue(): bool
    {
        return in_array($this->status, self::UNFINISHED, true)
            && $this->due_date !== null
            && $this->due_date->toDateString() < app(BusinessCalendar::class)->today();
    }

    /**
     * What a department is asked, all of it sees. What it asks, its head does.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if (self::areAllSeenBy($viewer)) {
            return;
        }

        if ($viewer->department === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(fn (Builder $any) => $any
            ->where('department_requests.to_department', $viewer->department)
            ->when($viewer->is_department_head, fn (Builder $any) => $any->orWhere('department_requests.from_department', $viewer->department)));
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->open()->where('department_requests.due_date', '<', app(BusinessCalendar::class)->today());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeNotOverdue(Builder $query): void
    {
        $query->where(fn (Builder $any) => $any
            ->whereNotIn('department_requests.status', self::UNFINISHED)
            ->orWhereNull('department_requests.due_date')
            ->orWhere('department_requests.due_date', '>=', app(BusinessCalendar::class)->today()));
    }

    /**
     * Those the other department has not finished with.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('department_requests.status', self::UNFINISHED);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * The work its department was given for it.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['status', 'handled_by', 'reply', 'reject_reason', 'completion_note', 'decided_at', 'completed_at']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_department' => Department::class,
            'to_department' => Department::class,
            'due_date' => 'immutable_date',
            'status' => DeptRequestStatus::class,
            'decided_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
