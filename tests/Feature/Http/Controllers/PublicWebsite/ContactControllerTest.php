<?php

namespace Tests\Feature\Http\Controllers\PublicWebsite;

use App\Enums\NotificationType;
use App\Enums\SiteMessageStatus;
use App\Enums\SystemRole;
use App\Models\SiteMessage;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ContactControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.turnstile.secret_key' => 'test-secret']);
        Notification::fake();
    }

    public function test_a_visitor_sends_a_message(): void
    {
        $this->captcha(true);

        $response = $this->contact()->assertCreated();

        $this->assertSame('', $response->getContent());
        $message = SiteMessage::query()->sole();
        $this->assertSame(['نور', '+963 944-123456', 'PHARMACY_PURCHASE', 'نريد الشراء'], [$message->name, $message->phone, $message->type->value, $message->message]);
        $this->assertSame(SiteMessageStatus::New, $message->status);
        $this->assertTrue($message->created_at->equalTo('2027-03-10 09:00:00'));
    }

    /**
     * @param  list<SystemRole>  $expected
     */
    #[DataProvider('recipients')]
    public function test_it_tells_who_reads_that_type(string $type, array $expected): void
    {
        $this->captcha(true);
        $users = [];

        foreach ([SystemRole::SalesManager, SystemRole::Monitoring, SystemRole::Executive, SystemRole::It] as $role) {
            $users[$role->value] = User::factory()->withRole($role)->create();
        }

        $former = User::factory()->withRole(SystemRole::SalesManager)->create();
        $former->forceFill(['deactivated_at' => now()])->save();

        $this->contact(['type' => $type])->assertCreated();

        foreach ($users as $role => $user) {
            in_array(SystemRole::from($role), $expected, true)
                ? Notification::assertSentToTimes($user, UserNotification::class, 1)
                : Notification::assertNotSentTo($user, UserNotification::class);
        }

        Notification::assertNotSentTo($former, UserNotification::class);
    }

    /**
     * @return array<string, array{string, list<SystemRole>}>
     */
    public static function recipients(): array
    {
        return [
            'an inquiry' => ['INQUIRY', [SystemRole::SalesManager]],
            'a pharmacy' => ['PHARMACY_PURCHASE', [SystemRole::SalesManager]],
            'a complaint' => ['COMPLAINT', [SystemRole::SalesManager, SystemRole::Monitoring]],
        ];
    }

    public function test_the_notification_names_the_sender_and_not_the_phone_or_the_text(): void
    {
        $this->captcha(true);
        $manager = User::factory()->withRole(SystemRole::SalesManager)->create();

        $this->contact()->assertCreated();

        Notification::assertSentTo($manager, fn (UserNotification $notification): bool => $notification->type === NotificationType::SiteMessageNew
            && $notification->body === 'صيدلية تريد الشراء · نور'
            && $notification->refId === SiteMessage::query()->sole()->id);
    }

    public function test_a_refused_token_sends_nothing(): void
    {
        $this->captcha(false);

        $this->contact()->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors(['captcha_token']);

        $this->assertSame(0, SiteMessage::query()->count());
        Notification::assertNothingSent();
    }

    public function test_a_message_is_received_while_turnstile_is_down(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->contact()->assertCreated();

        $this->assertSame(1, SiteMessage::query()->count());
    }

    #[DataProvider('invalidFields')]
    public function test_a_wrong_field_is_refused_before_the_token_is_used(string $field, mixed $value): void
    {
        $this->captcha(true);

        $this->contact([$field => $value])->assertUnprocessable()->assertJsonValidationErrors([$field]);

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function invalidFields(): array
    {
        return [
            'no name' => ['name', null],
            'a long name' => ['name', str_repeat('ا', 101)],
            'no phone' => ['phone', null],
            'a short phone' => ['phone', '123-456'],
            'a long phone' => ['phone', str_repeat('1', 21)],
            'a phone in words' => ['phone', 'call me 0944123456'],
            'an unknown type' => ['type', 'SPAM'],
            'no message' => ['message', ' '],
            'a long message' => ['message', str_repeat('ا', 2001)],
            'no token' => ['captcha_token', null],
            'a long token' => ['captcha_token', str_repeat('a', 2049)],
        ];
    }

    public function test_a_phone_in_arabic_digits_is_kept_in_latin_ones(): void
    {
        $this->captcha(true);

        $this->contact(['phone' => '٠٩٤٤١٢٣٤٥٦'])->assertCreated();

        $this->assertSame('0944123456', SiteMessage::query()->sole()->phone);
    }

    public function test_an_address_sends_five_messages_an_hour(): void
    {
        $this->captcha(true);
        // A mistake does not count.
        $this->contact(['name' => null])->assertUnprocessable();

        foreach (range(1, 5) as $number) {
            $this->contact()->assertCreated();
        }

        $this->travel(10)->minutes();
        $this->contact()->assertTooManyRequests()->assertHeader('Retry-After', '3000')->assertJsonPath('code', 'too_many_requests');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->contact()->assertCreated();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->travel(51)->minutes();
        $this->contact()->assertCreated();
    }

    public function test_visitors_behind_a_trusted_proxy_have_a_limit_each(): void
    {
        $this->captcha(true);
        config(['trustedproxy.proxies' => '127.0.0.1']);

        foreach (range(1, 5) as $number) {
            $this->from203('10')->assertCreated();
        }

        $this->from203('10')->assertTooManyRequests();
        $this->from203('11')->assertCreated();
    }

    public function test_an_address_that_a_visitor_claims_is_ignored(): void
    {
        $this->captcha(true);

        foreach (range(1, 5) as $number) {
            $this->from203((string) $number)->assertCreated();
        }

        $this->from203('6')->assertTooManyRequests();
    }

    /**
     * @return TestResponse<Response>
     */
    private function from203(string $host): TestResponse
    {
        return $this->withHeader('X-Forwarded-For', "203.0.113.{$host}")->contact();
    }

    private function captcha(bool $isAccepted): void
    {
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => $isAccepted, 'error-codes' => $isAccepted ? [] : ['invalid-input-response']])]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return TestResponse<Response>
     */
    private function contact(array $changes = []): TestResponse
    {
        return $this->postJson('/api/v1/public/contact', [
            'name' => 'نور',
            'phone' => '+963 944-123456',
            'type' => 'PHARMACY_PURCHASE',
            'message' => 'نريد الشراء',
            'captcha_token' => 'token',
            ...$changes,
        ]);
    }
}
