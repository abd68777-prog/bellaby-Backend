<?php

namespace App\Models;

use App\Auth\DataScope;
use App\Enums\DeliveryDecision;
use App\Enums\DeliveryRequestType;
use App\Enums\DeliveryStatus;
use App\Enums\DisputeStatus;
use App\Enums\SystemRole;
use App\Models\Concerns\Auditable;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Database\Factories\DeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * What an agent handed to a customer. It is owed until collected, cancelled or
 * written off.
 *
 * @property int $id
 * @property int $agent_id
 * @property int $customer_id
 * @property DeliveryStatus $status
 * @property CarbonImmutable $delivered_at
 * @property string $expected_payment_date Business date, Y-m-d.
 * @property ?string $note
 * @property string $estimated_value
 * @property int $created_by
 * @property ?CarbonImmutable $collected_at
 * @property ?DeliveryRequestType $request_type
 * @property ?string $request_reason
 * @property ?CarbonImmutable $requested_at
 * @property ?int $requested_by
 * @property ?User $requester
 * @property ?DeliveryDecision $decision
 * @property ?string $decision_reason
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property Agent $agent
 * @property Customer $customer
 * @property User $creator
 * @property ?User $decider
 * @property ?User $onBehalfOf
 * @property ?Dispute $latestDispute
 * @property Collection<int, DeliveryLine> $lines
 */
#[Fillable(['agent_id', 'customer_id', 'status', 'delivered_at', 'expected_payment_date', 'note', 'estimated_value', 'created_by', 'collected_at', 'request_type', 'request_reason', 'requested_at', 'requested_by', 'decision', 'decision_reason', 'decided_by', 'decided_at', 'on_behalf_of_id'])]
class Delivery extends Model
{
    use Auditable;

    /** @use HasFactory<DeliveryFactory> */
    use HasFactory;

    /**
     * What `App\Http\Resources\DeliveryResource` reads.
     */
    public const array RELATIONS = ['agent.governorates', 'customer', 'lines.batch.item', 'creator', 'decider', 'onBehalfOf', 'latestDispute'];

    /**
     * Owed: not paid, cancelled or written off.
     */
    public const array OPEN = [DeliveryStatus::Unpaid, DeliveryStatus::ApprovalPending];

    /**
     * A debt this many days late is stalled.
     */
    public const int STALLED_AFTER_DAYS = 30;

    public $timestamps = false;

    public function reference(): string
    {
        return sprintf('DLV-%06d', $this->id);
    }

    /**
     * Its legal file is still open. Needs `latestDispute` loaded.
     */
    public function hasOpenDispute(): bool
    {
        $dispute = $this->latestDispute;

        return $dispute !== null && ! in_array($dispute->status, DisputeStatus::closed(), true);
    }

    /**
     * Days past the expected payment date of a debt that is still owed.
     */
    public function daysOverdue(): int
    {
        $today = app(BusinessCalendar::class)->today();

        if (! in_array($this->status, self::OPEN, true) || $this->expected_payment_date >= $today) {
            return 0;
        }

        return (int) CarbonImmutable::parse($this->expected_payment_date)->diffInDays(CarbonImmutable::parse($today));
    }

    /**
     * Long overdue, and with no legal file open. Needs `latestDispute` loaded.
     */
    public function isStalled(): bool
    {
        return $this->daysOverdue() >= self::STALLED_AFTER_DAYS && ! $this->hasOpenDispute();
    }

    /**
     * An agent's account sees its own deliveries, a user limited to
     * governorates those to the customers in them.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $scope = DataScope::of($viewer);

        if (! $scope->isLimited()) {
            return;
        }

        if ($viewer->agent_id !== null || $viewer->hasRole(SystemRole::Agent)) {
            $scope->limitByAgent($query, 'deliveries.agent_id');
        } else {
            $query->whereHas('customer', fn (Builder $customers) => $scope->limitByGovernorate($customers, 'customers.governorate_id'));
        }
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('deliveries.status', self::OPEN);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereIn('deliveries.status', self::OPEN)->where('deliveries.expected_payment_date', '<', app(BusinessCalendar::class)->today());
    }

    /**
     * Those whose `isStalled()` is true.
     *
     * @param  Builder<self>  $query
     */
    public function scopeStalled(Builder $query): void
    {
        $lastDay = CarbonImmutable::parse(app(BusinessCalendar::class)->today())->subDays(self::STALLED_AFTER_DAYS)->toDateString();

        $query->open()
            ->where('deliveries.expected_payment_date', '<=', $lastDay)
            ->whereDoesntHave('latestDispute', fn (Builder $dispute) => $dispute->whereNotIn('disputes.status', DisputeStatus::closed()));
    }

    /**
     * The customers of a region, as it was in the month each payment falls due:
     * a governorate that moves counts in its new region from the next month.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInRegion(Builder $query, int $regionId): void
    {
        $query->whereHas('customer', fn (Builder $customers) => $customers->whereRaw(<<<'SQL'
            COALESCE(
                (SELECT history.region_id FROM governorate_regions AS history
                    WHERE history.governorate_id = customers.governorate_id
                        AND history.effective_month <= DATE_FORMAT(deliveries.expected_payment_date, '%Y-%m')
                    ORDER BY history.effective_month DESC LIMIT 1),
                (SELECT governorate.region_id FROM governorates AS governorate WHERE governorate.id = customers.governorate_id)
            ) = ?
            SQL, [$regionId]));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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
     * @return HasMany<DeliveryLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(DeliveryLine::class)->orderBy('id');
    }

    /**
     * @return HasOne<Dispute, $this>
     */
    public function latestDispute(): HasOne
    {
        return $this->hasOne(Dispute::class)->latestOfMany('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        // No value: holders of `audit.view`, such as Monitoring, may not see sale
        // prices, and a value over its quantity is one.
        return [
            ...$this->only(['customer_id', 'status', 'expected_payment_date', 'collected_at']),
            'pending_request' => $this->status !== DeliveryStatus::ApprovalPending ? null : [
                'type' => $this->request_type,
                'reason' => $this->request_reason,
            ],
            'decision' => $this->decision === null ? null : [
                'type' => $this->request_type,
                'outcome' => $this->decision,
                'reason' => $this->decision_reason,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'delivered_at' => 'datetime',
            'estimated_value' => 'decimal:2',
            'collected_at' => 'datetime',
            'request_type' => DeliveryRequestType::class,
            'requested_at' => 'datetime',
            'decision' => DeliveryDecision::class,
            'decided_at' => 'datetime',
        ];
    }
}
