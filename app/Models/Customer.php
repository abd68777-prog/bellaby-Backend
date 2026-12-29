<?php

namespace App\Models;

use App\Auth\DataScope;
use App\Enums\SystemRole;
use App\Models\Concerns\Auditable;
use App\Support\ArabicName;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A pharmacy that an agent sells to. Each agent keeps their own.
 *
 * @property int $id
 * @property int $agent_id
 * @property string $name
 * @property string $normalized_name
 * @property int $governorate_id
 * @property string $phone
 * @property string $address
 * @property ?int $visit_point_id
 * @property int $created_by
 * @property ?CarbonImmutable $first_delivery_at
 * @property ?CarbonImmutable $last_delivery_at
 * @property CarbonImmutable $created_at
 * @property Agent $agent
 * @property Governorate $governorate
 * @property User $creator
 * @property ?VisitPoint $visitPoint
 * @property ?string $unpaid_value Loaded by `withSum(...)` of the open deliveries.
 */
#[Fillable(['agent_id', 'name', 'governorate_id', 'phone', 'address', 'visit_point_id', 'created_by'])]
class Customer extends Model
{
    use Auditable;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * What `App\Http\Resources\CustomerResource` reads.
     */
    public const array RELATIONS = ['agent.governorates', 'governorate', 'creator', 'visitPoint.type'];

    protected static function booted(): void
    {
        static::saving(fn (self $customer) => $customer->normalized_name = ArabicName::normalize($customer->name));
    }

    /**
     * An agent's account sees its own customers, a user limited to
     * governorates the customers in them.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $scope = DataScope::of($viewer);

        if ($viewer->agent_id !== null || $viewer->hasRole(SystemRole::Agent)) {
            $scope->limitByAgent($query, 'customers.agent_id');
        } else {
            $scope->limitByGovernorate($query, 'customers.governorate_id');
        }
    }

    /**
     * Those still owed.
     *
     * @return HasMany<Delivery, $this>
     */
    public function openDeliveries(): HasMany
    {
        return $this->hasMany(Delivery::class)->whereIn('status', Delivery::OPEN);
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return BelongsTo<Governorate, $this>
     */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<VisitPoint, $this>
     */
    public function visitPoint(): BelongsTo
    {
        return $this->belongsTo(VisitPoint::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['agent_id', 'name', 'governorate_id', 'phone', 'address', 'visit_point_id']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['first_delivery_at' => 'datetime', 'last_delivery_at' => 'datetime'];
    }
}
