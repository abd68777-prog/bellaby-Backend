<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\SiteMessageStatus;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\SiteMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class HandleSiteMessage
{
    /**
     * @throws ApiException When someone handled it already.
     */
    public function handle(User $user, SiteMessage $message, string $note): SiteMessage
    {
        return DB::transaction(function () use ($user, $message, $note): SiteMessage {
            $message = SiteMessage::query()->lockForUpdate()->findOrFail($message->id);

            if ($message->status === SiteMessageStatus::Handled) {
                throw new ApiException(ErrorCode::InvalidStatus, details: [
                    'current_status' => $message->status,
                    'changed_by' => new UserRefResource($message->handler),
                    'changed_at' => $message->handled_at?->toIso8601ZuluString(),
                ]);
            }

            $message->audited(AuditAction::SiteMessageHandle, fn () => $message->update([
                'status' => SiteMessageStatus::Handled,
                'handled_by' => $user->id,
                'handled_at' => now(),
                'handling_note' => $note,
            ]));

            return $message;
        });
    }
}
