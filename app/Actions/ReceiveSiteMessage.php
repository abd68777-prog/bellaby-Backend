<?php

namespace App\Actions;

use App\Enums\NotificationType;
use App\Enums\SiteMessageStatus;
use App\Enums\SiteMessageType;
use App\Models\SiteMessage;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

final readonly class ReceiveSiteMessage
{
    /**
     * Tells who handles the messages, and of a complaint monitoring too.
     *
     * @param  array{name: string, phone: string, type: string, message: string}  $data  Validated.
     */
    public function handle(array $data): SiteMessage
    {
        return DB::transaction(function () use ($data): SiteMessage {
            $message = SiteMessage::query()->create([...$data, 'status' => SiteMessageStatus::New, 'created_at' => now()]);
            $permissions = $message->type === SiteMessageType::Complaint
                ? [SiteMessage::HANDLE, SiteMessage::VIEW_COMPLAINTS]
                : [SiteMessage::HANDLE];

            Notification::send(
                User::permission($permissions)->whereNull('deactivated_at')->get(),
                (new UserNotification(NotificationType::SiteMessageNew, "{$message->type->label()} · {$message->name}", $message->id))->afterCommit(),
            );

            return $message;
        });
    }
}
