<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\SecurityEventAction;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Block;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class HandleSecurityEvent
{
    private const int ATTEMPTS = 3;

    public function __construct(private SaveBlock $saveBlock) {}

    /**
     * @throws ApiException When the attempt is handled already, or holds nothing to block.
     */
    public function handle(SecurityEvent $event, SecurityEventAction $action, string $note, User $handledBy): SecurityEvent
    {
        return DB::transaction(function () use ($event, $action, $note, $handledBy): SecurityEvent {
            $event = SecurityEvent::query()->lockForUpdate()->findOrFail($event->id);

            if ($event->handled_at !== null) {
                throw new ApiException(ErrorCode::AlreadyHandled, details: $this->firstDecision($event));
            }

            $block = $action === SecurityEventAction::Blocked ? $this->block($event, $note, $handledBy) : null;

            $event->audited(AuditAction::SecurityEventHandle, fn () => $event->forceFill([
                'action' => $action,
                'note' => $note,
                'handled_by' => $handledBy->id,
                'handled_at' => now(),
                'block_id' => $block?->id,
            ])->save());

            return $event;
        }, self::ATTEMPTS);
    }

    /**
     * An earlier attempt may have blocked the same value: one block is enough.
     */
    private function block(SecurityEvent $event, string $reason, User $handledBy): Block
    {
        $target = $event->blockTarget();

        if ($target === null) {
            throw ApiException::forField(ErrorCode::ValidationFailed, 'action', __('validation.custom.action.nothing_to_block'));
        }

        return $this->saveBlock->createOrFind($target[0], $target[1], $reason, $handledBy);
    }

    /**
     * An attempt that a block refused was never decided by anyone.
     *
     * @return array<string, mixed>
     */
    private function firstDecision(SecurityEvent $event): array
    {
        $decision = $event->handledBy === null ? [] : [
            'current_status' => $event->action,
            'decided_by' => new UserRefResource($event->handledBy),
        ];

        return [...$decision, 'decided_at' => $event->handled_at, 'reason' => $event->note, 'on_behalf_of' => null];
    }
}
