<?php

namespace App\Models;

use App\Enums\RecallEventType;
use Carbon\CarbonInterface;
use Database\Factories\RecallEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A suspension of a batch or the lifting of one. Never changed or removed.
 *
 * @property int $id
 * @property RecallEventType $type
 * @property int $batch_id
 * @property string $reason
 * @property int $user_id
 * @property ?int $on_behalf_of_id
 * @property CarbonInterface $occurred_at
 * @property Batch $batch
 * @property User $user
 * @property ?User $onBehalfOf
 */
#[Fillable(['type', 'batch_id', 'reason', 'user_id', 'on_behalf_of_id', 'occurred_at'])]
class RecallEvent extends Model
{
    /** @use HasFactory<RecallEventFactory> */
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
        return ['type' => RecallEventType::class, 'batch_id' => 'integer', 'occurred_at' => 'datetime'];
    }
}
