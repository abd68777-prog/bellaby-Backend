<?php

namespace App\Models;

use App\Enums\StockHoldKind;
use App\Enums\StockMovementRefType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $location_id
 * @property int $batch_id
 * @property StockHoldKind $kind
 * @property int $quantity
 */
#[Fillable(['location_id', 'batch_id', 'kind', 'quantity', 'ref_type', 'ref_id', 'held_at', 'released_at'])]
class StockHold extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => StockHoldKind::class,
            'quantity' => 'integer',
            'ref_type' => StockMovementRefType::class,
            'held_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }
}
