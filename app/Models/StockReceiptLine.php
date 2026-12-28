<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One batch of a receipt, and the ledger movement that brought it in.
 *
 * @property int $id
 * @property int $stock_receipt_id
 * @property int $batch_id
 * @property int $quantity
 * @property bool $batch_created
 * @property int $stock_movement_id
 * @property Batch $batch
 */
#[Fillable(['stock_receipt_id', 'batch_id', 'quantity', 'batch_created', 'stock_movement_id'])]
class StockReceiptLine extends Model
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
        return ['batch_id' => 'integer', 'quantity' => 'integer', 'batch_created' => 'boolean', 'stock_movement_id' => 'integer'];
    }
}
