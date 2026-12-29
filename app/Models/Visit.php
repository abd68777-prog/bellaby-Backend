<?php

namespace App\Models;

use App\Auth\DataScope;
use App\Enums\FlagRefType;
use App\Enums\InterestLevel;
use App\Enums\PhotoStatus;
use App\Enums\UploadPurpose;
use App\Enums\UserType;
use App\Enums\VisitEndSource;
use App\Enums\VisitStatus;
use App\Enums\VisitVerification;
use App\Models\Concerns\Auditable;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
 * @property ?User $decider
 * @property Collection<int, VisitItem> $items
 * @property Collection<int, Item> $discussedItems
 * @property Collection<int, Flag> $flags
 * @property Collection<int, Upload> $photos Whoever sent them; show only the representative's.
 */
#[Fillable(['client_uuid', 'rep_id', 'visit_point_id', 'started_at', 'ended_at', 'next_action', 'verification_status', 'decided_by', 'decided_at', 'decision_reason', 'attendance_session_id', 'met', 'purpose_id', 'outcome_id', 'not_met_reason_id', 'follow_up_date', 'start_lat', 'start_lng', 'start_accuracy_m', 'start_is_mock', 'end_lat', 'end_lng', 'end_accuracy_m', 'end_is_mock', 'end_source', 'distance_m', 'range_m_used', 'photo_status', 'received_at', 'met_person', 'interest_level', 'custom_outcome', 'objections', 'notes', 'sync_batch_id'])]
class Visit extends Model
{
    use Auditable;

    /** @use HasFactory<VisitFactory> */
    use HasFactory;

    /**
     * What `App\Http\Resources\VisitResource` reads.
     */
    public const array RELATIONS = [
        'rep', 'visitPoint.type', 'visitPoint.specialty', 'purpose', 'outcome', 'notMetReason',
        'items.item', 'items.batch', 'discussedItems', 'flags.subject', 'flags.closer', 'photos', 'decider',
    ];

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
     * A representative sees their own, a supervisor those of their
     * governorates' representatives, and whoever only follows customers those
     * of the points that are customers.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        DataScope::of($user)->limitByRep($query, 'visits.rep_id');

        if ($user->type !== UserType::Rep && ! $user->hasAnyPermission(['visits.view', 'visits.decide'])) {
            $query->whereHas('visitPoint.customer');
        }
    }

    public function status(): VisitStatus
    {
        return $this->ended_at === null ? VisitStatus::InProgress : VisitStatus::Completed;
    }

    /**
     * Null while the visit is open.
     */
    public function durationMinutes(): ?int
    {
        return $this->ended_at === null ? null : (int) $this->started_at->diffInMinutes($this->ended_at);
    }

    /**
     * How a flag about the visit names it, by the business day it started.
     */
    public function flagTitle(): string
    {
        $day = app(BusinessCalendar::class)->dateOf($this->started_at->toImmutable());

        return "زيارة {$this->visitPoint->name} — {$day}";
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
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return HasMany<Flag, $this>
     */
    public function flags(): HasMany
    {
        return $this->hasMany(Flag::class, 'ref_id')->where('ref_type', FlagRefType::Visit)->orderBy('id');
    }

    /**
     * The photos name the visit by the identifier the phone gave it, so anyone
     * could name it: only those of its representative are its own.
     *
     * @return HasMany<Upload, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(Upload::class, 'visit_client_uuid', 'client_uuid')->where('purpose', UploadPurpose::VisitPhoto)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['rep_id', 'visit_point_id', 'started_at', 'ended_at', 'verification_status', 'decision_reason']);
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
