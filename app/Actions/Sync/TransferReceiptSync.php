<?php

namespace App\Actions\Sync;

use App\Actions\SaveTransfer;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Enums\TransferStatus;
use App\Models\RejectedReceipt;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * The representative says goods on their way have arrived.
 */
final readonly class TransferReceiptSync implements SyncHandler
{
    public function __construct(private SaveTransfer $transfers) {}

    public function references(array $record): array
    {
        return [];
    }

    public function handle(SyncContext $context, array $record): SyncOutcome
    {
        $data = SyncRules::check($record, [
            'transfer_id' => ['required', 'integer'],
            'received_at' => ['required', ...SyncRules::MOMENT],
        ]);

        $transfer = Transfer::query()->lockForUpdate()->find($data['transfer_id']);

        if ($transfer === null || $transfer->toLocation->user_id !== $context->rep->id) {
            SyncRules::refuse('transfer_id');
        }

        $at = SyncRules::moment($data['received_at']);

        if ($transfer->status === TransferStatus::Received) {
            return SyncOutcome::duplicate($transfer->id, error: ErrorCode::TransferAlreadyReceived);
        }

        if ($transfer->status === TransferStatus::Cancelled) {
            $this->keepAttempt($context->rep, $transfer, $record['client_uuid'], $at);

            // Returned, not thrown: the attempt must stay.
            return SyncOutcome::rejected(ErrorCode::TransferCancelled);
        }

        $this->transfers->receive($context->rep, $transfer, $at);

        return SyncOutcome::updated($transfer->id);
    }

    /**
     * Once for a record, however often the phone sends it.
     */
    private function keepAttempt(User $rep, Transfer $transfer, string $clientUuid, CarbonImmutable $at): void
    {
        $attempt = RejectedReceipt::query()->firstOrCreate(
            ['client_uuid' => $clientUuid],
            ['transfer_id' => $transfer->id, 'user_id' => $rep->id, 'attempted_at' => $at, 'received_at' => now()],
        );

        if (! $attempt->wasRecentlyCreated) {
            return;
        }

        $told = collect([$transfer->creator, $transfer->canceller])
            ->filter()
            ->unique('id')
            ->reject(fn (User $user): bool => $user->isDeactivated());

        Notification::send(
            $told,
            (new UserNotification(NotificationType::TransferReceiptRejected, "{$transfer->reference()}: {$rep->name}", $transfer->id))->afterCommit(),
        );
    }
}
