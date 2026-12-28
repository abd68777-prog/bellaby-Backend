<?php

namespace App\Models;

use App\Enums\BlockType;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\BlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A device, email or phone that may not sign in until the block is lifted.
 *
 * @property int $id
 * @property BlockType $type
 * @property string $value
 * @property string $reason
 * @property int $created_by
 * @property CarbonImmutable $created_at
 * @property ?CarbonImmutable $lifted_at
 * @property ?string $lift_reason
 * @property ?int $lifted_by
 * @property User $createdBy
 * @property ?User $liftedBy
 */
#[Fillable(['type', 'value', 'reason', 'created_by'])]
class Block extends Model
{
    use Auditable;

    /** @use HasFactory<BlockFactory> */
    use HasFactory;

    public static function isActiveFor(BlockType $type, ?string $value): bool
    {
        return $value !== null && self::query()->activeFor($type, $value)->exists();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActiveFor(Builder $query, BlockType $type, string $value): void
    {
        $query->where(['type' => $type, 'value' => $value])->whereNull('lifted_at');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'type' => $this->type,
            'value' => $this->value,
            'reason' => $this->reason,
            'lifted_at' => $this->lifted_at,
            'lift_reason' => $this->lift_reason,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function liftedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BlockType::class,
            'created_at' => 'immutable_datetime',
            'lifted_at' => 'immutable_datetime',
        ];
    }
}
