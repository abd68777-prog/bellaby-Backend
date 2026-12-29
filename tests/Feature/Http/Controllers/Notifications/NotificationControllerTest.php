<?php

namespace Tests\Feature\Http\Controllers\Notifications;

use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/notifications';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->withRole(SystemRole::Logistics)->create();
        $this->actingAs($this->user, 'clerk');
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL.'/read-all')->assertUnauthorized();
        $this->postJson(self::URL.'/'.Str::uuid().'/read')->assertUnauthorized();
    }

    public function test_a_user_sees_their_own_from_the_newest_with_how_many_are_unread(): void
    {
        $old = $this->tell($this->user, NotificationType::LowStock, 'حليب: 5 / 10', 7);
        $this->travel(1)->minutes();
        $new = $this->tell($this->user, NotificationType::AppUpdateAvailable, '2.0.0');
        $this->tell(User::factory()->create(), NotificationType::LowStock, 'لغيره', 8);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.*.id', [$new, $old])
            ->assertJsonPath('unread_count', 2)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.ref_type', null)
            ->assertJsonPath('data.0.ref_id', null)
            ->assertJsonPath('data.1', [
                'id' => $old,
                'type' => 'low_stock',
                'title' => 'صنف تحت الحد الأدنى',
                'body' => 'حليب: 5 / 10',
                'ref_type' => 'item',
                'ref_id' => 7,
                'read_at' => null,
                'created_at' => '2027-03-10T09:00:00Z',
                'screen' => 'W02',
            ]);
    }

    public function test_the_unread_count_stays_whatever_is_listed(): void
    {
        $read = $this->tell($this->user);
        $unread = [$this->tell($this->user), $this->tell($this->user)];
        $this->postJson(self::URL."/{$read}/read")->assertNoContent();

        $this->assertEqualsCanonicalizing($unread, $this->getJson(self::URL.'?unread=true')->assertOk()->assertJsonPath('unread_count', 2)->json('data.*.id'));
        $this->getJson(self::URL.'?unread=false')->assertOk()->assertJsonPath('data.*.id', [$read])->assertJsonPath('unread_count', 2);
        $this->getJson(self::URL.'?per_page=1&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('unread_count', 2)->assertJsonPath('meta.last_page', 3);
        $this->getJson(self::URL.'?unread=maybe')->assertUnprocessable()->assertJsonValidationErrors(['unread']);
    }

    #[DataProvider('screens')]
    public function test_a_notification_opens_the_screen_of_its_recipients_role(SystemRole $role, string $guard, string $screen): void
    {
        $user = ($role === SystemRole::Rep ? User::factory()->rep() : User::factory())->withRole($role)->create();
        $this->tell($user, NotificationType::BatchSuspended);
        Auth::forgetGuards();
        $this->actingAs($user, $guard);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.screen', $screen);
    }

    /**
     * @return array<string, array{SystemRole, string, string}>
     */
    public static function screens(): array
    {
        return [
            'a representative' => [SystemRole::Rep, 'rep', 'R20'],
            'an agent' => [SystemRole::Agent, 'clerk', 'A04'],
            'an employee' => [SystemRole::Logistics, 'clerk', 'W18'],
        ];
    }

    public function test_reading_one_again_keeps_when_it_was_first_read(): void
    {
        $id = $this->tell($this->user);
        $this->postJson(self::URL."/{$id}/read")->assertNoContent();
        $this->travel(1)->hours();

        $this->postJson(self::URL."/{$id}/read")->assertNoContent();

        $this->getJson(self::URL)->assertJsonPath('data.0.read_at', '2027-03-10T09:00:00Z')->assertJsonPath('unread_count', 0);
    }

    public function test_the_notification_of_another_receives_a_404(): void
    {
        $other = User::factory()->create();
        $id = $this->tell($other);

        foreach ([$id, (string) Str::uuid(), '7'] as $missing) {
            $this->postJson(self::URL."/{$missing}/read")->assertNotFound();
        }

        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_reading_all_leaves_those_of_others_and_what_was_read_before(): void
    {
        $other = User::factory()->create();
        $this->tell($other);
        $first = $this->tell($this->user);
        $this->tell($this->user);
        $this->postJson(self::URL."/{$first}/read")->assertNoContent();
        $this->travel(1)->hours();

        $this->postJson(self::URL.'/read-all')->assertNoContent();

        $this->assertSame([0, 1], [$this->user->unreadNotifications()->count(), $other->unreadNotifications()->count()]);
        $this->assertSame('2027-03-10 09:00:00', $this->user->notifications()->findOrFail($first)->read_at?->toDateTimeString());
    }

    public function test_the_list_takes_as_many_queries_however_long_it_is(): void
    {
        $this->tell($this->user);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $count();
        $short = $count();

        foreach (range(1, 4) as $ignored) {
            $this->tell($this->user);
        }

        $this->assertSame($short, $count());
    }

    private function tell(User $user, NotificationType $type = NotificationType::LowStock, string $body = 'حليب', ?int $refId = null): string
    {
        $known = $user->notifications()->pluck('id');
        $user->notifyNow(new UserNotification($type, $body, $refId), ['database']);

        return $user->notifications()->whereNotIn('id', $known)->sole()->id;
    }
}
