<?php

namespace App\Actions;

use App\Enums\NotificationType;
use App\Enums\SecurityEventKind;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

final class RecordSecurityEvent
{
    /**
     * Clients retry on their own, so the same attempt counts once an hour.
     */
    private const int REPEAT_AFTER_SECONDS = 3600;

    public function __construct(private readonly Request $request) {}

    public function handle(SecurityEventKind $kind, ?string $email = null, ?string $phone = null, ?string $deviceIdentifier = null): void
    {
        $attempt = [
            'kind' => $kind->value,
            'email' => $email,
            'phone' => $phone,
            'device_identifier' => $deviceIdentifier,
            'ip' => $this->request->ip(),
        ];

        if (! Cache::add('security-event:'.hash('sha256', json_encode($attempt, JSON_THROW_ON_ERROR)), true, self::REPEAT_AFTER_SECONDS)) {
            return;
        }

        $event = SecurityEvent::query()->create([
            ...$attempt,
            'occurred_at' => now(),
            // Already refused by a block: listed for information only.
            'handled_at' => $kind === SecurityEventKind::BlockedAttempt ? now() : null,
        ]);

        if ($event->handled_at === null) {
            Notification::send(
                User::permission('security.manage')->whereNull('deactivated_at')->get(),
                (new UserNotification(NotificationType::SecurityEvent, $kind->label().': '.($email ?? $phone), $event->id))->afterCommit(),
            );
        }
    }
}
