<?php

namespace App\Models;

use App\Enums\BlockType;
use Database\Factories\BlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A device, email or phone that may not sign in until the block is lifted.
 */
#[Fillable(['type', 'value', 'reason', 'created_by'])]
class Block extends Model
{
    /** @use HasFactory<BlockFactory> */
    use HasFactory;

    public static function isActiveFor(BlockType $type, ?string $value): bool
    {
        return $value !== null && self::query()
            ->where(['type' => $type, 'value' => $value])
            ->whereNull('lifted_at')
            ->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BlockType::class,
            'lifted_at' => 'immutable_datetime',
        ];
    }
}
