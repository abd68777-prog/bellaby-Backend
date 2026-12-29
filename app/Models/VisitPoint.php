<?php

namespace App\Models;

use App\Auth\DataScope;
use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\UserType;
use App\Enums\VisitPointDisabledReason;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Models\Concerns\Auditable;
use App\Support\ArabicName;
use Carbon\CarbonImmutable;
use Database\Factories\VisitPointFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A place representatives visit, such as a pharmacy or a clinic.
 *
 * @property int $id
 * @property ?string $client_uuid
 * @property int $type_id
 * @property ?int $specialty_id
 * @property string $name
 * @property string $normalized_name
 * @property ?string $phone
 * @property int $governorate_id
 * @property ?string $address
 * @property VisitPointStatus $status
 * @property VisitPointReviewState $review_state
 * @property float $lat
 * @property float $lng
 * @property float $accuracy_m
 * @property bool $is_mock
 * @property ?int $merged_into_id
 * @property ?VisitPointDisabledReason $disabled_reason
 * @property ?string $disabled_note
 * @property CarbonImmutable $created_at
 * @property ?int $visits_count Selected by `withDetails()`, as are the next three.
 * @property ?string $last_visit_at
 * @property ?string $next_action
 * @property ?string $my_last_visit_at
 * @property ?int $flag_id
 * @property ?ListEntry $specialty
 * @property Governorate $governorate
 * @property int $created_by
 * @property ListEntry $type
 * @property User $creator
 * @property ?Customer $customer
 */
#[Fillable(['client_uuid', 'type_id', 'specialty_id', 'name', 'phone', 'governorate_id', 'address', 'lat', 'lng', 'accuracy_m', 'status', 'review_state', 'merged_into_id', 'disabled_reason', 'disabled_note', 'created_by', 'is_mock'])]
class VisitPoint extends Model
{
    use Auditable;

    /** @use HasFactory<VisitPointFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'ACTIVE', 'review_state' => 'PENDING_REVIEW'];

    protected static function booted(): void
    {
        static::saving(fn (self $point) => $point->normalized_name = ArabicName::normalize($point->name));
    }

    /**
     * A representative and a supervisor see the points of their governorates,
     * everyone else all of them.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        DataScope::of($viewer)->limitByGovernorate($query, 'visit_points.governorate_id');
    }

    /**
     * What `App\Http\Resources\VisitPointResource` reads. Rejected visits are
     * left out; a representative also gets the day of their own last one.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithDetails(Builder $query, User $viewer): void
    {
        $visits = fn () => Visit::query()->counted()->whereColumn('visits.visit_point_id', 'visit_points.id');
        $mine = $viewer->type === UserType::Rep ? $viewer->id : 0;

        $query->with(['type', 'specialty', 'governorate', 'creator', 'customer.agent.governorates'])->addSelect([
            'visit_points.*',
            'visits_count' => $visits()->selectRaw('COUNT(*)'),
            'last_visit_at' => self::lastVisitAt(),
            'next_action' => $visits()->select('next_action')->orderByDesc('started_at')->orderByDesc('id')->limit(1),
            'my_last_visit_at' => $visits()->selectRaw('MAX(started_at)')->where('rep_id', $mine),
            // A possible duplicate before a new point: it has something to do.
            'flag_id' => Flag::query()->select('id')
                ->whereColumn('flags.ref_id', 'visit_points.id')
                ->where(['ref_type' => FlagRefType::VisitPoint, 'status' => FlagStatus::Open])
                ->orderBy('type')
                ->limit(1),
        ]);
    }

    /**
     * When the point of the outer query was last visited.
     *
     * @return Builder<Visit>
     */
    public static function lastVisitAt(): Builder
    {
        return Visit::query()->counted()->whereColumn('visits.visit_point_id', 'visit_points.id')->selectRaw('MAX(started_at)');
    }

    /**
     * @return HasMany<Visit, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    /**
     * @return BelongsTo<ListEntry, $this>
     */
    public function specialty(): BelongsTo
    {
        return $this->belongsTo(ListEntry::class, 'specialty_id');
    }

    /**
     * @return BelongsTo<Governorate, $this>
     */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['name', 'type_id', 'specialty_id', 'phone', 'address', 'governorate_id', 'status', 'review_state', 'disabled_reason', 'disabled_note', 'merged_into_id']);
    }

    /**
     * @return BelongsTo<ListEntry, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ListEntry::class, 'type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasOne<Customer, $this>
     */
    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => VisitPointStatus::class,
            'review_state' => VisitPointReviewState::class,
            'disabled_reason' => VisitPointDisabledReason::class,
            'lat' => 'float',
            'lng' => 'float',
            'accuracy_m' => 'float',
            'is_mock' => 'boolean',
        ];
    }
}
