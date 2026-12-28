<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Why a count was sent back to be counted again.
 *
 * @property int $id
 * @property int $stock_count_id
 * @property string $reason
 * @property int $returned_by
 * @property ?int $on_behalf_of_id
 * @property Carbon $returned_at
 * @property User $returner
 * @property ?User $onBehalfOf
 */
#[Fillable(['reason', 'returned_by', 'on_behalf_of_id', 'returned_at'])]
class StockCountReturn extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<User, $this>
     */
    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['returned_at' => 'datetime'];
    }
}
