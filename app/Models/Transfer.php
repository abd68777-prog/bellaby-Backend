<?php

namespace App\Models;

use App\Enums\SettingGroup;
use App\Enums\TransferStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Stock sent from a warehouse to an agent or a representative. Written by
 * `App\Actions\SaveTransfer` only.
 *
 * @property int $id
 * @property int $from_location_id
 * @property int $to_location_id
 * @property TransferStatus $status
 * @property ?int $sample_request_id
 * @property ?string $note
 * @property int $created_by
 * @property Carbon $created_at
 * @property ?int $received_by
 * @property ?Carbon $received_at The server's time for an agent, the device's for a representative.
 * @property ?int $cancelled_by
 * @property ?Carbon $cancelled_at
 * @property ?string $cancel_reason
 * @property Location $fromLocation
 * @property Location $toLocation
 * @property User $creator
 * @property ?User $receiver
 * @property ?User $canceller
 * @property Collection<int, TransferLine> $lines
 */
#[Fillable(['from_location_id', 'to_location_id', 'status', 'sample_request_id', 'note', 'created_by', 'created_at', 'received_by', 'received_at', 'cancelled_by', 'cancelled_at', 'cancel_reason'])]
class Transfer extends Model
{
    use Auditable;

    public $timestamps = false;

    /**
     * `reference()` in SQL, to search by it. LPAD would cut a longer id.
     */
    public const string REFERENCE_SQL = "CONCAT('TRF-', LPAD(transfers.id, GREATEST(6, LENGTH(transfers.id)), '0'))";

    /**
     * What the resource reads.
     */
    public const array RELATIONS = [
        'fromLocation.user', 'fromLocation.agent', 'toLocation.user', 'toLocation.agent',
        'creator', 'receiver', 'canceller', 'lines.batch.item', 'rejectedReceipts.user',
    ];

    /**
     * The app's confirmations that came after it was cancelled.
     *
     * @return HasMany<RejectedReceipt, $this>
     */
    public function rejectedReceipts(): HasMany
    {
        return $this->hasMany(RejectedReceipt::class)->orderBy('received_at')->orderBy('id');
    }

    public function reference(): string
    {
        return sprintf('TRF-%06d', $this->id);
    }

    /**
     * Those on their way to a representative's bag.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingReceiptBy(Builder $query, User $rep): void
    {
        $query->whereIn('transfers.to_location_id', Location::query()->select('id')->where('user_id', $rep->id))
            ->where('transfers.status', TransferStatus::InTransit);
    }

    /**
     * Those on their way for as long as the setting allows, or longer.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUnconfirmed(Builder $query): void
    {
        $hours = (int) Setting::valuesOf(SettingGroup::General)['transfer_unconfirmed_alert_hours'];

        $query->where('transfers.status', TransferStatus::InTransit)->where('transfers.created_at', '<=', now()->subHours($hours));
    }

    /**
     * Those sent to a place the viewer sees.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('transfers.to_location_id', Location::query()->visibleTo($viewer)->select('id'));
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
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
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * In the order they were sent.
     *
     * @return HasMany<TransferLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(TransferLine::class)->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'from_location_id' => $this->from_location_id,
            'to_location_id' => $this->to_location_id,
            'status' => $this->status,
            'sample_request_id' => $this->sample_request_id,
            'note' => $this->note,
            'lines' => $this->lines->map(fn (TransferLine $line): array => $line->only(['batch_id', 'quantity']))->all(),
            'received_at' => $this->received_at,
            'cancelled_at' => $this->cancelled_at,
            'cancel_reason' => $this->cancel_reason,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_location_id' => 'integer',
            'to_location_id' => 'integer',
            'status' => TransferStatus::class,
            'created_at' => 'datetime',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
