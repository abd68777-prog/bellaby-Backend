<?php

namespace App\Models;

use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A line of the stock ledger. Written by `App\Actions\StockLedger` only, and
 * never changed: a mistake is undone by a reversal.
 *
 * @property int $id
 * @property int $batch_id
 * @property ?int $from_location_id
 * @property ?int $to_location_id
 * @property int $quantity
 * @property StockMovementKind $kind
 * @property StockMovementRefType $ref_type
 * @property int $ref_id
 * @property ?int $reverses_id
 * @property int $user_id
 * @property Carbon $occurred_at When it happened; the device's time for the app.
 * @property Carbon $received_at When the server got it.
 * @property Batch $batch
 * @property ?Location $fromLocation
 * @property ?Location $toLocation
 * @property User $user
 */
#[Fillable(['batch_id', 'from_location_id', 'to_location_id', 'quantity', 'kind', 'ref_type', 'ref_id', 'reverses_id', 'user_id', 'occurred_at', 'received_at'])]
class StockMovement extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'kind' => StockMovementKind::class,
            'ref_type' => StockMovementRefType::class,
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }
}
