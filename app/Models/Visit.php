<?php

namespace App\Models;

use App\Enums\VisitVerification;
use Carbon\CarbonImmutable;
use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A representative's visit to a point.
 *
 * @property int $id
 * @property int $rep_id
 * @property int $visit_point_id
 * @property ?string $client_uuid
 * @property ?int $attendance_session_id
 * @property ?bool $met
 * @property ?int $purpose_id
 * @property ?int $outcome_id
 * @property ?int $not_met_reason_id
 * @property ?string $follow_up_date Business date, Y-m-d.
 * @property CarbonImmutable $started_at
 * @property ?CarbonImmutable $ended_at
 * @property ?string $next_action
 * @property VisitVerification $verification_status
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property ?string $decision_reason
 * @property User $rep
 * @property VisitPoint $visitPoint
 * @property ?ListEntry $purpose
 * @property ?ListEntry $outcome
 * @property ?ListEntry $notMetReason
 */
#[Fillable(['client_uuid', 'rep_id', 'visit_point_id', 'started_at', 'ended_at', 'next_action', 'verification_status', 'decided_by', 'decided_at', 'decision_reason', 'attendance_session_id', 'met', 'purpose_id', 'outcome_id', 'not_met_reason_id', 'follow_up_date'])]
class Visit extends Model
{
    /** @use HasFactory<VisitFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['verification_status' => 'OK'];

    /**
     * Rejected visits are left out of every figure.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->where('visits.verification_status', '!=', VisitVerification::Rejected);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rep_id');
    }

    /**
     * @return BelongsTo<VisitPoint, $this>
     */
    public function visitPoint(): BelongsTo
    {
        return $this->belongsTo(VisitPoint::class);
    }

    /**
     * @return BelongsTo<ListEntry, $this>
     */
    public function purpose(): BelongsTo
    {
        return $this->belongsTo(ListEntry::class, 'purpose_id');
    }

    /**
     * @return BelongsTo<ListEntry, $this>
     */
    public function outcome(): BelongsTo
    {
        return $this->belongsTo(ListEntry::class, 'outcome_id');
    }

    /**
     * @return BelongsTo<ListEntry, $this>
     */
    public function notMetReason(): BelongsTo
    {
        return $this->belongsTo(ListEntry::class, 'not_met_reason_id');
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'verification_status' => VisitVerification::class,
            'decided_at' => 'datetime',
            'met' => 'boolean',
        ];
    }
}
