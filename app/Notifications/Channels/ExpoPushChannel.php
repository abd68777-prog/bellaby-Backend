<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends a push through Expo to the phones the representative is signed in on.
 */
final readonly class ExpoPushChannel
{
    public function __construct(
        #[Config('services.expo.push_url')] private string $url,
        #[Config('services.expo.access_token')] private ?string $accessToken,
    ) {}

    public function send(User $user, UserNotification $notification): void
    {
        $devices = $user->devices()->whereNull('revoked_at')->whereNotNull('push_token')->get()->values();

        if ($devices->isEmpty()) {
            return;
        }

        $push = $notification->toPush($user);
        $request = Http::acceptJson()->connectTimeout(3)->timeout(10);

        if (filled($this->accessToken)) {
            $request->withToken((string) $this->accessToken);
        }

        // Expo answers with one ticket per message, in the same order.
        $tickets = $request
            ->post($this->url, $devices->map(fn ($device): array => [
                'to' => $device->push_token,
                'sound' => 'default',
                'priority' => 'high',
                ...$push,
            ])->all())
            ->throw()
            ->json('data', []);

        foreach ($devices as $index => $device) {
            $ticket = $tickets[$index] ?? [];

            if (($ticket['status'] ?? null) !== 'error') {
                continue;
            }

            // The app was removed; it registers a new token when it is back.
            if (($ticket['details']['error'] ?? null) === 'DeviceNotRegistered') {
                $device->update(['push_token' => null]);

                continue;
            }

            Log::warning('Expo refused a push.', ['device_id' => $device->id, 'error' => $ticket['details']['error'] ?? null]);
        }
    }
}
