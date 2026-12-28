<?php

namespace App\Models;

use App\Enums\BatchStatus;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Units of an item with one batch number and expiry date.
 *
 * @property int $id
 * @property int $item_id
 * @property string $batch_no
 * @property string $expiry_date Y-m-d.
 * @property BatchStatus $status
 * @property Item $item
 */
#[Fillable(['item_id', 'batch_no', 'expiry_date', 'status'])]
class Batch extends Model
{
    /** @use HasFactory<BatchFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'ACTIVE'];

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['item_id' => 'integer', 'status' => BatchStatus::class];
    }
}
