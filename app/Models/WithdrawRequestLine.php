<?php

namespace App\Models;

use Database\Factories\WithdrawRequestLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $withdraw_request_id
 * @property int $batch_id
 * @property int $requested_quantity
 * @property ?int $actual_quantity
 * @property Batch $batch
 */
#[Fillable(['withdraw_request_id', 'batch_id', 'requested_quantity', 'actual_quantity'])]
class WithdrawRequestLine extends Model
{
    /** @use HasFactory<WithdrawRequestLineFactory> */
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
        return ['batch_id' => 'integer', 'requested_quantity' => 'integer', 'actual_quantity' => 'integer'];
    }
}
