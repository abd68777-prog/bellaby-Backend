<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One batch of a transfer.
 *
 * @property int $id
 * @property int $transfer_id
 * @property int $batch_id
 * @property int $quantity
 * @property Batch $batch
 */
#[Fillable(['transfer_id', 'batch_id', 'quantity'])]
class TransferLine extends Model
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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['batch_id' => 'integer', 'quantity' => 'integer'];
    }
}
