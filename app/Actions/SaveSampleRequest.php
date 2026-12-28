<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Enums\SampleRequestStatus;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\SampleRequest;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Asks for samples, and closes a request that will not be dispatched.
 * Dispatching one is part of `SaveTransfer`.
 */
final readonly class SaveSampleRequest
{
    /**
     * @param  array{rep_id: int|string, reason: string, lines: array<int, array{item_id: int|string, quantity: int|string}>}  $data  Validated.
     */
    public function create(User $user, array $data): SampleRequest
    {
        return DB::transaction(function () use ($user, $data): SampleRequest {
            $request = SampleRequest::query()->create([
                'rep_id' => (int) $data['rep_id'],
                'requested_by' => $user->id,
                'status' => SampleRequestStatus::New,
                'reason' => $data['reason'],
                'created_at' => now(),
            ]);

            foreach ($data['lines'] as $line) {
                $request->lines()->create(['item_id' => (int) $line['item_id'], 'requested_quantity' => (int) $line['quantity']]);
            }

            $request->recordAudit(AuditAction::SampleRequestCreate, after: $request->auditSnapshot());

            $dispatchers = User::permission('transfers.create')->whereNull('deactivated_at')->get();
            Notification::send($dispatchers, (new UserNotification(NotificationType::SampleRequestNew, $request->reference(), $request->id))->afterCommit());

            return $request;
        });
    }

    /**
     * @throws ApiException When it is no longer new.
     */
    public function reject(User $user, SampleRequest $request, string $reason): SampleRequest
    {
        return DB::transaction(function () use ($user, $request, $reason): SampleRequest {
            $request = $this->lockNew($request);

            $request->audited(AuditAction::SampleRequestReject, fn () => $request->update([
                'status' => SampleRequestStatus::Rejected,
                'reject_reason' => $reason,
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]));

            $requester = $request->requester()->firstOrFail();

            if (! $requester->isDeactivated()) {
                $requester->notify((new UserNotification(NotificationType::SampleRequestRejected, $request->reference(), $request->id))->afterCommit());
            }

            return $request;
        });
    }

    /**
     * @throws ApiException When it is no longer new.
     */
    public function cancel(User $user, SampleRequest $request, ?string $reason): SampleRequest
    {
        return DB::transaction(function () use ($user, $request, $reason): SampleRequest {
            $request = $this->lockNew($request);

            $request->audited(AuditAction::SampleRequestCancel, fn () => $request->update([
                'status' => SampleRequestStatus::Cancelled,
                'cancel_reason' => $reason,
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]));

            return $request;
        });
    }

    private function lockNew(SampleRequest $request): SampleRequest
    {
        $request = SampleRequest::query()->lockForUpdate()->findOrFail($request->id);

        if ($request->status !== SampleRequestStatus::New) {
            throw new ApiException(ErrorCode::InvalidStatus, details: [
                'current_status' => $request->status,
                'changed_by' => $request->decider === null ? null : new UserRefResource($request->decider),
                'changed_at' => $request->decided_at,
            ]);
        }

        return $request;
    }
}
