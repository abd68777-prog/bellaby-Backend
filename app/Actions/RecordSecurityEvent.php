<?php

namespace App\Actions;

use App\Enums\SecurityEventKind;
use App\Models\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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

        SecurityEvent::query()->create([
            ...$attempt,
            'occurred_at' => now(),
            // Already refused by a block: listed for information only.
            'handled_at' => $kind === SecurityEventKind::BlockedAttempt ? now() : null,
        ]);
    }
}
