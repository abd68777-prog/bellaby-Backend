<?php

namespace App\Models;

use Database\Factories\StockCountLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One batch as it was found on the shelf.
 *
 * @property int $id
 * @property int $stock_count_id
 * @property int $batch_id
 * @property int $actual_qty
 * @property int $expected_qty
 * @property Carbon $counted_at
 * @property int $counted_by
 * @property int $last_movement_id
 * @property bool $superseded
 * @property bool $expected_recalculated
 * @property Batch $batch
 * @property User $counter
 */
#[Fillable(['batch_id', 'actual_qty', 'expected_qty', 'counted_at', 'counted_by', 'last_movement_id', 'superseded', 'expected_recalculated'])]
class StockCountLine extends Model
{
    /** @use HasFactory<StockCountLineFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @var array<string, mixed> */
    protected $attributes = ['superseded' => false, 'expected_recalculated' => false];

    public function difference(): int
    {
        return $this->actual_qty - $this->expected_qty;
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'batch_id' => 'integer',
            'actual_qty' => 'integer',
            'expected_qty' => 'integer',
            'counted_at' => 'datetime',
            'last_movement_id' => 'integer',
            'superseded' => 'boolean',
            'expected_recalculated' => 'boolean',
        ];
    }
}
