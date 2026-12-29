<?php

namespace App\Models;

use Database\Factories\DeliveryLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $delivery_id
 * @property int $batch_id
 * @property int $quantity
 * @property string $unit_price The price of the day it was delivered.
 * @property Batch $batch
 */
#[Fillable(['delivery_id', 'batch_id', 'quantity', 'unit_price'])]
class DeliveryLine extends Model
{
    /** @use HasFactory<DeliveryLineFactory> */
    use HasFactory;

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
        return ['quantity' => 'integer', 'unit_price' => 'decimal:2'];
    }
}
