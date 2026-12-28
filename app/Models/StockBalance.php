<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $location_id
 * @property int $batch_id
 * @property int $on_hand
 * @property int $held The sum of its open holds.
 */
#[Fillable(['location_id', 'batch_id', 'on_hand', 'held'])]
class StockBalance extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['on_hand' => 'integer', 'held' => 'integer'];
    }
}
