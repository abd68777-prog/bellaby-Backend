<?php

namespace App\Models;

use App\Enums\DiscrepancySource;
use Database\Factories\StockDiscrepancyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A difference found between what the books say a place holds and what it does.
 *
 * @property int $id
 * @property int $location_id
 * @property int $item_id
 * @property ?int $batch_id
 * @property int $expected
 * @property int $actual
 * @property DiscrepancySource $source
 * @property string $ref_type
 * @property int $ref_id
 * @property ?int $flag_id
 * @property Carbon $created_at
 * @property Location $location
 * @property Item $item
 * @property ?Batch $batch
 */
#[Fillable(['location_id', 'item_id', 'batch_id', 'expected', 'actual', 'source', 'ref_type', 'ref_id', 'flag_id'])]
class StockDiscrepancy extends Model
{
    /** @use HasFactory<StockDiscrepancyFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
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
        return ['source' => DiscrepancySource::class, 'expected' => 'integer', 'actual' => 'integer'];
    }
}
