<?php

namespace App\Models;

use Database\Factories\VisitItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A sample or promotional material handed out on a visit. Which of the two it
 * is, the item says.
 *
 * @property int $id
 * @property int $visit_id
 * @property int $item_id
 * @property int $batch_id
 * @property int $quantity
 * @property ?string $unit_cost Copied when the stock left the bag.
 * @property bool $after_suspension
 * @property Item $item
 * @property Visit $visit
 * @property Batch $batch
 */
#[Fillable(['visit_id', 'item_id', 'batch_id', 'quantity', 'unit_cost', 'after_suspension'])]
class VisitItem extends Model
{
    /** @use HasFactory<VisitItemFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @var array<string, mixed> */
    protected $attributes = ['after_suspension' => false];

    /**
     * @return BelongsTo<Visit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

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
        return ['quantity' => 'integer', 'unit_cost' => 'decimal:2', 'after_suspension' => 'boolean'];
    }
}
