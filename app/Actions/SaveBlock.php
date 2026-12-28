<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\BlockType;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Block;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Blocks a device, an email or a phone, and lifts the block again.
 */
final readonly class SaveBlock
{
    /**
     * Two requests at once lock the same gap in the index. The database then
     * ends one of them, whose second run finds the other's block.
     */
    private const int ATTEMPTS = 3;

    /**
     * @throws ApiException When the value is blocked already.
     */
    public function create(BlockType $type, string $value, string $reason, User $createdBy): Block
    {
        return DB::transaction(function () use ($type, $value, $reason, $createdBy): Block {
            $block = $this->createOrFind($type, $value, $reason, $createdBy);

            if (! $block->wasRecentlyCreated) {
                throw ApiException::forField(ErrorCode::BlockDuplicate, 'value');
            }

            return $block;
        }, self::ATTEMPTS);
    }

    /**
     * The block in force for the value, new or not. Run it in a transaction.
     */
    public function createOrFind(BlockType $type, string $value, string $reason, User $createdBy): Block
    {
        $block = Block::query()->activeFor($type, $value)->lockForUpdate()->first();

        if ($block === null) {
            $block = Block::query()->create(['type' => $type, 'value' => $value, 'reason' => $reason, 'created_by' => $createdBy->id]);
            $block->recordAudit(AuditAction::BlockCreate, after: $block->only(['type', 'value', 'reason']));
        }

        return $block;
    }

    /**
     * @throws ApiException When the block is lifted already.
     */
    public function lift(Block $block, string $reason, User $liftedBy): Block
    {
        return DB::transaction(function () use ($block, $reason, $liftedBy): Block {
            $block = Block::query()->lockForUpdate()->findOrFail($block->id);

            if ($block->lifted_at !== null) {
                throw new ApiException(ErrorCode::AlreadyLifted);
            }

            $block->audited(AuditAction::BlockLift, fn () => $block
                ->forceFill(['lifted_at' => now(), 'lift_reason' => $reason, 'lifted_by' => $liftedBy->id])
                ->save());

            return $block;
        });
    }
}
