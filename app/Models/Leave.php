<?php

namespace App\Models;

use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\LeaveStatus;
use App\Enums\SystemRole;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\LeaveFactory;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The days an employee asks to be away, and what was decided.
 *
 * @property int $id
 * @property ?string $client_uuid
 * @property int $user_id
 * @property int $approver_id The manager at the time of the request.
 * @property string $from_date Business date, Y-m-d.
 * @property string $to_date Business date, Y-m-d, included.
 * @property ?string $reason
 * @property LeaveStatus $status
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property ?string $decision_reason
 * @property ?CarbonImmutable $cancelled_at
 * @property CarbonImmutable $created_at
 * @property User $employee
 * @property User $approver
 * @property ?User $decider
 * @property ?User $onBehalfOf
 */
#[Fillable(['client_uuid', 'user_id', 'approver_id', 'from_date', 'to_date', 'reason', 'status', 'decided_by', 'decided_at', 'decision_reason', 'on_behalf_of_id', 'cancelled_at', 'created_at'])]
class Leave extends Model
{
    use Auditable;

    /** @use HasFactory<LeaveFactory> */
    use HasFactory;

    /**
     * The permission that deciding takes.
     */
    public const string DECIDE = 'leaves.approve';

    /**
     * What `App\Http\Resources\LeaveResource` reads.
     */
    public const array RELATIONS = ['employee', 'approver', 'decider'];

    /**
     * Those that keep the days taken.
     */
    public const array STANDING = [LeaveStatus::Pending, LeaveStatus::Approved];

    public $timestamps = false;

    /**
     * The leaves whose decision is the viewer's: those they are the manager of;
     * those of whoever delegated to them; and, for the executive, those whose
     * manager can decide no longer. A delegation never reaches the leave of a
     * department head.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDecidableBy(Builder $query, User $viewer): void
    {
        $delegator = $viewer->currentDelegation()?->delegator;
        $isExecutive = $viewer->hasRole(SystemRole::Executive);
        $ableToDecide = fn () => User::permission(self::DECIDE)->whereNull('deactivated_at')->select('users.id');

        $query->where(function (Builder $any) use ($viewer, $delegator, $isExecutive, $ableToDecide): void {
            $any->where('leaves.approver_id', $viewer->id);

            if ($delegator !== null) {
                $any->orWhere(fn (Builder $delegated) => $delegated
                    ->where(function (Builder $theirs) use ($delegator, $ableToDecide): void {
                        $theirs->where('leaves.approver_id', $delegator->id);

                        // What falls to the executive falls to who stands in.
                        if ($delegator->hasRole(SystemRole::Executive)) {
                            $theirs->orWhereNotIn('leaves.approver_id', $ableToDecide());
                        }
                    })
                    ->whereHas('employee', fn (Builder $employee) => $employee->where('is_department_head', false)));
            }

            if ($isExecutive) {
                $any->orWhereNotIn('leaves.approver_id', $ableToDecide());
            }
        });
    }

    /**
     * Those that excuse the employee from a day.
     *
     * @param  Builder<self>  $query
     * @param  string|Expression  $day  A date, or a column that holds one.
     */
    public function scopeApprovedOn(Builder $query, string|Expression $day): void
    {
        $query->where('leaves.status', LeaveStatus::Approved)
            ->where('leaves.from_date', '<=', $day)
            ->where('leaves.to_date', '>=', $day);
    }

    /**
     * Adds `absence_flags_to_close`: the missed days that approving would clear.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithAbsenceFlags(Builder $query): void
    {
        $query->addSelect(['absence_flags_to_close' => Flag::query()
            ->selectRaw('COUNT(*)')
            ->whereColumn('flags.ref_id', 'leaves.user_id')
            ->whereColumn('flags.occurrence', '>=', 'leaves.from_date')
            ->whereColumn('flags.occurrence', '<=', 'leaves.to_date')
            ->where(['flags.ref_type' => FlagRefType::User, 'flags.type' => FlagType::Attendance, 'flags.status' => FlagStatus::Open])]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        // Without the reason, often a medical or family one: holders of
        // `audit.view` may not read other people's leaves.
        return [
            ...$this->only(['user_id', 'approver_id', 'status', 'decision_reason', 'decided_at']),
            'from' => $this->from_date,
            'to' => $this->to_date,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => LeaveStatus::class, 'decided_at' => 'datetime', 'cancelled_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
