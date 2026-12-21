<?php

namespace Tests\Feature\Notifications;

use App\Enums\NotificationType;
use App\Models\Device;
use App\Models\User;
use App\Notifications\Channels\ExpoPushChannel;
use App\Notifications\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class UserNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function notification(): UserNotification
    {
        return new UserNotification(NotificationType::TransferInTransit, 'صيدلية الشفاء: 40 علبة', 12);
    }

    public function test_a_rep_gets_a_list_entry_and_a_push_without_the_details(): void
    {
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok']]])]);
        $rep = User::factory()->rep()->create();
        Device::factory()->for($rep)->create(['push_token' => 'ExponentPushToken[a]']);

        $rep->notify($this->notification());

        $entry = $rep->notifications()->sole();
        $this->assertSame('transfer_in_transit', $entry->type);
        $this->assertSame([
            'title' => NotificationType::TransferInTransit->label(),
            'body' => 'صيدلية الشفاء: 40 علبة',
            'ref_type' => NotificationType::TransferInTransit->refType()?->value,
            'ref_id' => 12,
        ], $entry->data);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->data() === [[
            'to' => 'ExponentPushToken[a]',
            'sound' => 'default',
            'priority' => 'high',
            'title' => $entry->data['title'],
            'data' => [
                'notification_id' => $entry->id,
                'type' => 'transfer_in_transit',
                'ref_type' => $entry->data['ref_type'],
                'ref_id' => 12,
                'screen' => 'R21',
            ],
        ]]);
    }

    public function test_each_channel_is_queued_on_its_own(): void
    {
        Queue::fake();

        User::factory()->rep()->create()->notify($this->notification());
        User::factory()->create()->notify($this->notification());

        $channels = Queue::pushed(SendQueuedNotifications::class)->map(fn (SendQueuedNotifications $job): array => $job->channels);
        $this->assertSame([['database'], [ExpoPushChannel::class], ['database']], $channels->all());
    }

    public function test_a_deactivated_user_gets_nothing(): void
    {
        $rep = User::factory()->rep()->deactivated()->create();
        Device::factory()->for($rep)->create(['push_token' => 'ExponentPushToken[a]']);

        $rep->notify($this->notification());

        $this->assertDatabaseCount('notifications', 0);
        Http::assertNothingSent();
    }

    public function test_only_signed_in_phones_with_a_token_get_the_push(): void
    {
        $rep = User::factory()->rep()->create();
        Device::factory()->for($rep)->revoked()->create(['push_token' => 'ExponentPushToken[old]']);
        Device::factory()->for($rep)->create(['push_token' => null]);
        Device::factory()->create(['push_token' => 'ExponentPushToken[other]']);

        $rep->notify($this->notification());

        Http::assertNothingSent();
        $this->assertSame(1, $rep->notifications()->count());
    }

    public function test_only_the_token_that_expo_reports_dead_is_removed(): void
    {
        Http::fake(['exp.host/*' => Http::response(['data' => [
            ['status' => 'ok'],
            ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']],
            ['status' => 'error', 'details' => ['error' => 'MessageRateExceeded']],
        ]])]);
        $rep = User::factory()->rep()->create();
        $devices = Device::factory()->for($rep)->count(3)->sequence(
            ['push_token' => 'ExponentPushToken[live]'],
            ['push_token' => 'ExponentPushToken[dead]'],
            ['push_token' => 'ExponentPushToken[busy]'],
        )->create();

        $rep->notify($this->notification());

        $this->assertSame(
            ['ExponentPushToken[live]', null, 'ExponentPushToken[busy]'],
            $devices->map(fn (Device $device): ?string => $device->refresh()->push_token)->all(),
        );
    }

    public function test_an_expo_outage_fails_the_push_so_the_queue_repeats_it(): void
    {
        Http::fake(['exp.host/*' => Http::response(status: 503)]);
        $rep = User::factory()->rep()->create();
        Device::factory()->for($rep)->create(['push_token' => 'ExponentPushToken[a]']);

        $this->expectException(RequestException::class);

        app(ExpoPushChannel::class)->send($rep, $this->notification());
    }
}
