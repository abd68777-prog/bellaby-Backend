<?php

namespace App\Models;

use Database\Factories\AgentReturnLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $agent_return_id
 * @property int $batch_id
 * @property int $quantity
 * @property ?int $received_quantity
 * @property Batch $batch
 */
#[Fillable(['agent_return_id', 'batch_id', 'quantity', 'received_quantity'])]
class AgentReturnLine extends Model
{
    /** @use HasFactory<AgentReturnLineFactory> */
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
        return ['quantity' => 'integer', 'received_quantity' => 'integer'];
    }
}
