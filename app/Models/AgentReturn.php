<?php

namespace App\Models;

use App\Auth\DataScope;
use App\Enums\AgentReturnStatus;
use App\Enums\SystemRole;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\AgentReturnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What an agent sends back to a warehouse. Once approved the units are on their
 * way: held at the agent until the warehouse confirms them.
 *
 * @property int $id
 * @property int $agent_id
 * @property ?int $to_location_id
 * @property AgentReturnStatus $status
 * @property int $reason_id
 * @property ?string $note
 * @property bool $created_on_behalf_of_agent
 * @property int $created_by
 * @property CarbonImmutable $created_at
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property ?string $decision_reason
 * @property ?int $received_by
 * @property ?CarbonImmutable $received_at
 * @property Agent $agent
 * @property ?Location $toLocation
 * @property ListEntry $reason
 * @property User $creator
 * @property ?User $decider
 * @property ?User $onBehalfOf
 * @property ?User $receiver
 * @property Collection<int, AgentReturnLine> $lines
 */
#[Fillable(['agent_id', 'to_location_id', 'status', 'reason_id', 'note', 'created_on_behalf_of_agent', 'created_by', 'created_at', 'decided_by', 'decided_at', 'decision_reason', 'on_behalf_of_id', 'received_by', 'received_at'])]
class AgentReturn extends Model
{
    use Auditable;

    /** @use HasFactory<AgentReturnFactory> */
    use HasFactory;

    /**
     * What `App\Http\Resources\AgentReturnResource` reads.
     */
    public const array RELATIONS = ['agent.governorates', 'toLocation', 'reason', 'creator', 'decider', 'onBehalfOf', 'receiver', 'lines.batch.item'];

    public $timestamps = false;

    public function reference(): string
    {
        return sprintf('ART-%06d', $this->id);
    }

    /**
     * An agent's account sees its agency's returns. Who only receives them sees
     * those that were approved.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $scope = DataScope::of($viewer);

        if ($viewer->agent_id !== null || $viewer->hasRole(SystemRole::Agent)) {
            $scope->limitByAgent($query, 'agent_returns.agent_id');

            return;
        }

        if (! $viewer->checkPermissionTo('returns.decide') && ! $viewer->checkPermissionTo('agent_returns.create_on_behalf')) {
            $query->whereIn('agent_returns.status', [AgentReturnStatus::InTransit, AgentReturnStatus::Received]);
        }

        if ($scope->isLimited()) {
            $query->whereHas('agent.governorates', fn (Builder $governorates) => $scope->limitByGovernorate($governorates, 'governorates.id'));
        }
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    /**
     * @return BelongsTo<ListEntry, $this>
     */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(ListEntry::class, 'reason_id');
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
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<AgentReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(AgentReturnLine::class)->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            ...$this->only(['agent_id', 'to_location_id', 'status', 'reason_id', 'note', 'created_on_behalf_of_agent', 'decision_reason', 'decided_at', 'received_at']),
            'lines' => $this->lines()->get()->map(fn (AgentReturnLine $line): array => $line->only(['batch_id', 'quantity', 'received_quantity']))->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AgentReturnStatus::class,
            'created_on_behalf_of_agent' => 'boolean',
            'created_at' => 'datetime',
            'decided_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }
}
