<?php

namespace App\Models;

use App\Enums\InterestLevel;
use App\Enums\PhotoStatus;
use App\Enums\VisitEndSource;
use App\Enums\VisitVerification;
use Carbon\CarbonImmutable;
use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
 * @property ?float $start_lat
 * @property ?float $start_lng
 * @property ?float $start_accuracy_m
 * @property bool $start_is_mock
 * @property ?float $end_lat
 * @property ?float $end_lng
 * @property ?float $end_accuracy_m
 * @property ?bool $end_is_mock
 * @property ?VisitEndSource $end_source
 * @property ?float $distance_m From the start to the point.
 * @property ?int $range_m_used
 * @property PhotoStatus $photo_status
 * @property ?CarbonImmutable $received_at
 * @property ?string $met_person
 * @property ?InterestLevel $interest_level
 * @property ?string $custom_outcome
 * @property ?string $objections
 * @property ?string $notes
 * @property ?int $sync_batch_id
 * @property User $rep
 * @property VisitPoint $visitPoint
 * @property ?ListEntry $purpose
 * @property ?ListEntry $outcome
 * @property ?ListEntry $notMetReason
 */
#[Fillable(['client_uuid', 'rep_id', 'visit_point_id', 'started_at', 'ended_at', 'next_action', 'verification_status', 'decided_by', 'decided_at', 'decision_reason', 'attendance_session_id', 'met', 'purpose_id', 'outcome_id', 'not_met_reason_id', 'follow_up_date', 'start_lat', 'start_lng', 'start_accuracy_m', 'start_is_mock', 'end_lat', 'end_lng', 'end_accuracy_m', 'end_is_mock', 'end_source', 'distance_m', 'range_m_used', 'photo_status', 'received_at', 'met_person', 'interest_level', 'custom_outcome', 'objections', 'notes', 'sync_batch_id'])]
class Visit extends Model
{
    /** @use HasFactory<VisitFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['verification_status' => 'OK', 'photo_status' => 'NONE', 'start_is_mock' => false];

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
     * The samples and promotional materials handed out.
     *
     * @return HasMany<VisitItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(VisitItem::class);
    }

    /**
     * @return BelongsToMany<Item, $this>
     */
    public function discussedItems(): BelongsToMany
    {
        return $this->belongsToMany(Item::class, 'visit_discussed_items');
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
            'start_lat' => 'float',
            'start_lng' => 'float',
            'start_accuracy_m' => 'float',
            'start_is_mock' => 'boolean',
            'end_lat' => 'float',
            'end_lng' => 'float',
            'end_accuracy_m' => 'float',
            'end_is_mock' => 'boolean',
            'end_source' => VisitEndSource::class,
            'distance_m' => 'float',
            'range_m_used' => 'integer',
            'photo_status' => PhotoStatus::class,
            'received_at' => 'datetime',
            'interest_level' => InterestLevel::class,
        ];
    }
}
