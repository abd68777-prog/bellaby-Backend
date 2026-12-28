<?php

namespace App\Models;

use Database\Factories\SampleRequestLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sample_request_id
 * @property int $item_id
 * @property int $requested_quantity
 * @property ?int $dispatched_quantity
 * @property Item $item
 */
#[Fillable(['sample_request_id', 'item_id', 'requested_quantity', 'dispatched_quantity'])]
class SampleRequestLine extends Model
{
    /** @use HasFactory<SampleRequestLineFactory> */
    use HasFactory;

    public $timestamps = false;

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
        return ['item_id' => 'integer', 'requested_quantity' => 'integer', 'dispatched_quantity' => 'integer'];
    }
}
