<?php

namespace App\Http\Resources;

use App\Enums\NotificationType;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The contract's `Notification`, as its recipient sees it.
 *
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $recipient */
        $recipient = $request->user();

        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->data['title'],
            'body' => $this->data['body'],
            'ref_type' => $this->data['ref_type'],
            'ref_id' => $this->data['ref_id'],
            'read_at' => $this->read_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'screen' => NotificationType::from($this->type)->screenFor($recipient),
        ];
    }
}
