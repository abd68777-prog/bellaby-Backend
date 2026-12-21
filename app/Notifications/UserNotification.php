<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Enums\UserType;
use App\Models\User;
use App\Notifications\Channels\ExpoPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Every notification of the system: a row in the user's list and, for a
 * representative, a push to the phone.
 *
 *     $user->notify(new UserNotification(NotificationType::TaskAssigned, $task->title, $task->id));
 */
class UserNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  string  $body  Shown in the list only, so it may name customers and quantities.
     */
    public function __construct(
        public readonly NotificationType $type,
        public readonly string $body,
        public readonly ?int $refId = null,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    /**
     * @return list<string>
     */
    public function via(User $user): array
    {
        return $user->type === UserType::Rep ? ['database', ExpoPushChannel::class] : ['database'];
    }

    public function shouldSend(User $user): bool
    {
        return ! $user->isDeactivated();
    }

    public function databaseType(): string
    {
        return $this->type->value;
    }

    /**
     * @return array{title: string, body: string, ref_type: ?string, ref_id: ?int}
     */
    public function toDatabase(): array
    {
        return [
            'title' => $this->type->label(),
            'body' => $this->body,
            'ref_type' => $this->type->refType()?->value,
            'ref_id' => $this->refId,
        ];
    }

    /**
     * A phone shows it while locked, so by the contract it carries no name, no
     * quantity and no place: only the type's title.
     *
     * @return array{title: string, data: array<string, int|string|null>}
     */
    public function toPush(User $user): array
    {
        return [
            'title' => $this->type->label(),
            'data' => [
                'notification_id' => $this->id,
                'type' => $this->type->value,
                'ref_type' => $this->type->refType()?->value,
                'ref_id' => $this->refId,
                'screen' => $this->type->screenFor($user),
            ],
        ];
    }
}
