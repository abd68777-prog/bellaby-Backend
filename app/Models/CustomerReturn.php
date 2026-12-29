<?php

namespace App\Models;

use App\Enums\Responsibility;
use App\Enums\ReturnStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerReturnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * What a customer handed back from a line of a delivery.
 *
 * @property int $id
 * @property int $delivery_line_id
 * @property int $quantity
 * @property int $reason_id
 * @property ?string $note
 * @property ReturnStatus $status
 * @property ?Responsibility $responsibility
 * @property ?string $decision_reason
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property int $created_by
 * @property CarbonImmutable $created_at
 * @property DeliveryLine $line
 * @property ListEntry $reason
 * @property User $creator
 * @property ?User $decider
 * @property ?User $onBehalfOf
 * @property Collection<int, Upload> $attachments
 */
#[Fillable(['delivery_line_id', 'quantity', 'reason_id', 'note', 'status', 'responsibility', 'decision_reason', 'decided_by', 'decided_at', 'on_behalf_of_id', 'created_by', 'created_at'])]
class CustomerReturn extends Model
{
    use Auditable;

    /** @use HasFactory<CustomerReturnFactory> */
    use HasFactory;

    /**
     * What `App\Http\Resources\CustomerReturnResource` reads.
     */
    public const array RELATIONS = ['line.batch.item', 'line.delivery.customer', 'line.delivery.agent.governorates', 'reason', 'creator', 'decider', 'onBehalfOf', 'attachments'];

    /**
     * Taken back for good, so no longer owed for.
     */
    public const array ACCEPTED = [ReturnStatus::Restocked, ReturnStatus::Damaged];

    public $timestamps = false;

    public function reference(): string
    {
        return sprintf('CRT-%06d', $this->id);
    }

    /**
     * The returns of the deliveries the viewer sees.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereHas('line.delivery', fn (Builder $deliveries) => $deliveries->visibleTo($viewer));
    }

    /**
     * @return BelongsTo<DeliveryLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(DeliveryLine::class, 'delivery_line_id');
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
     * Its photos.
     *
     * @return BelongsToMany<Upload, $this>
     */
    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(Upload::class, 'customer_return_attachments')->orderBy('uploads.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['delivery_line_id', 'quantity', 'reason_id', 'note', 'status', 'responsibility', 'decision_reason', 'decided_at']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'status' => ReturnStatus::class,
            'responsibility' => Responsibility::class,
            'created_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }
}
