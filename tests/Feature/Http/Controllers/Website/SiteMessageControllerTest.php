<?php

namespace Tests\Feature\Http\Controllers\Website;

use App\Actions\HandleSiteMessage;
use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\SiteMessageStatus;
use App\Enums\SiteMessageType;
use App\Enums\SystemRole;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\SiteMessage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SiteMessageControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/site/messages';

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->manager = User::factory()->withRole(SystemRole::SalesManager)->create(['name' => 'سامر']);
        $this->signIn($this->manager);
    }

    public function test_the_messages_are_for_the_sales_manager_and_the_executive(): void
    {
        SiteMessage::factory()->create();

        foreach ([SystemRole::SalesManager, SystemRole::Executive] as $role) {
            $this->signIn(User::factory()->withRole($role)->create());
            $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data');
        }

        $this->signIn(User::factory()->withRole(SystemRole::It)->create());
        $this->getJson(self::URL)->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_monitoring_sees_the_complaints_alone(): void
    {
        $complaint = SiteMessage::factory()->create(['type' => SiteMessageType::Complaint, 'message' => 'تأخير بالتوصيل']);
        SiteMessage::factory()->create(['type' => SiteMessageType::Inquiry, 'message' => 'تأخير بالرد']);
        SiteMessage::factory()->create(['type' => SiteMessageType::PharmacyPurchase]);
        $this->signIn(User::factory()->withRole(SystemRole::Monitoring)->create());

        $this->assertSame([$complaint->id], $this->ids());
        $this->assertSame([$complaint->id], $this->ids(['q' => 'تأخير']));
        $this->assertSame([], $this->ids(['type' => 'INQUIRY']));
    }

    /**
     * @param  array<string, string>  $filters
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_the_list_is_filtered_and_sorted(array $filters, array $expected): void
    {
        SiteMessage::factory()->handled()->create(['name' => 'handled', 'type' => SiteMessageType::Complaint, 'created_at' => '2027-03-09 08:00:00']);
        SiteMessage::factory()->create(['name' => 'old', 'phone' => '0944123456', 'created_at' => '2027-03-01 08:00:00']);
        // Already the 8th in Damascus.
        SiteMessage::factory()->create(['name' => 'recent', 'message' => 'سعر الجملة', 'created_at' => '2027-03-07 22:00:00']);

        $response = $this->getJson(self::URL.'?'.http_build_query($filters))->assertOk();

        $this->assertSame($expected, $response->json('data.*.name'));
    }

    /**
     * @return array<string, array{array<string, string>, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'new first' => [[], ['recent', 'old', 'handled']],
            'newest' => [['sort' => '-created_at'], ['handled', 'recent', 'old']],
            'oldest' => [['sort' => 'created_at'], ['old', 'recent', 'handled']],
            'type' => [['type' => 'COMPLAINT'], ['handled']],
            'status' => [['status' => 'NEW'], ['recent', 'old']],
            'from' => [['from' => '2027-03-08'], ['recent', 'handled']],
            'to' => [['to' => '2027-03-07'], ['old']],
            'name' => [['q' => 'rece'], ['recent']],
            'phone' => [['q' => '4123'], ['old']],
            'text' => [['q' => 'الجملة'], ['recent']],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_a_wrong_filter_is_refused(string $field, string $value): void
    {
        $this->getJson(self::URL.'?'.http_build_query([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidFilters(): array
    {
        return ['type' => ['type', 'SPAM'], 'status' => ['status', 'OPEN'], 'sort' => ['sort', 'name']];
    }

    #[DataProvider('types')]
    public function test_the_sales_manager_handles_a_message_of_any_type(SiteMessageType $type): void
    {
        $message = SiteMessage::factory()->create(['type' => $type]);

        $this->postJson(self::URL."/{$message->id}/handle", ['note' => 'اتصلنا به'])->assertOk()
            ->assertJsonPath('data.status', 'HANDLED')
            ->assertJsonPath('data.handled_by.id', $this->manager->id)
            ->assertJsonPath('data.handled_at', '2027-03-10T09:00:00Z')
            ->assertJsonPath('data.handling_note', 'اتصلنا به');
    }

    /**
     * @return array<string, array{SiteMessageType}>
     */
    public static function types(): array
    {
        return array_column(array_map(fn (SiteMessageType $type): array => [$type->value, [$type]], SiteMessageType::cases()), 1, 0);
    }

    public function test_nobody_else_handles_one(): void
    {
        $message = SiteMessage::factory()->create(['type' => SiteMessageType::Complaint]);
        $url = self::URL."/{$message->id}/handle";

        foreach ([SystemRole::Executive, SystemRole::Monitoring, SystemRole::It] as $role) {
            $this->signIn(User::factory()->withRole($role)->create());
            $this->postJson($url, ['note' => 'x'])->assertForbidden();
        }

        Auth::forgetGuards();
        $this->postJson($url, ['note' => 'x'])->assertUnauthorized();
        $this->assertSame(SiteMessageStatus::New, $message->refresh()->status);
    }

    public function test_handling_needs_a_note_and_a_message(): void
    {
        $message = SiteMessage::factory()->create();

        foreach ([[], ['note' => ' '], ['note' => str_repeat('ا', 1001)]] as $body) {
            $this->postJson(self::URL."/{$message->id}/handle", $body)->assertUnprocessable()->assertJsonValidationErrors(['note']);
        }

        $this->postJson(self::URL.'/999/handle', ['note' => 'x'])->assertNotFound();
    }

    public function test_a_handled_message_says_who_handled_it(): void
    {
        $message = SiteMessage::factory()->create();
        $this->postJson(self::URL."/{$message->id}/handle", ['note' => 'الأولى'])->assertOk();
        $this->travel(1)->hours();
        $this->signIn(User::factory()->withRole(SystemRole::SalesManager)->create());

        $this->postJson(self::URL."/{$message->id}/handle", ['note' => 'الثانية'])->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'HANDLED')
            ->assertJsonPath('changed_by.id', $this->manager->id)
            ->assertJsonPath('changed_at', '2027-03-10T09:00:00Z');
        $this->assertSame('الأولى', $message->refresh()->handling_note);
    }

    public function test_the_second_of_two_at_once_is_refused(): void
    {
        $message = SiteMessage::factory()->create();
        $stale = SiteMessage::query()->findOrFail($message->id);
        app(HandleSiteMessage::class)->handle($this->manager, $message, 'الأولى');

        try {
            app(HandleSiteMessage::class)->handle($this->manager, $stale, 'الثانية');
            $this->fail('The second was accepted.');
        } catch (ApiException $exception) {
            $this->assertSame(ErrorCode::InvalidStatus, $exception->errorCode);
        }

        $this->assertSame('الأولى', $message->refresh()->handling_note);
    }

    public function test_the_log_does_not_say_who_wrote_or_what(): void
    {
        $message = SiteMessage::factory()->create();
        $this->postJson(self::URL."/{$message->id}/handle", ['note' => 'اتصلنا به'])->assertOk();

        $log = AuditLog::query()->where('action', AuditAction::SiteMessageHandle)->sole();

        $this->assertSame($this->manager->id, $log->user_id);
        $this->assertSame(['status' => 'NEW'], $log->before);
        $this->assertSame(['status' => 'HANDLED'], $log->after);
    }

    public function test_the_list_takes_the_same_queries_however_long_it_is(): void
    {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->ids();

            return count(DB::getQueryLog());
        };
        SiteMessage::factory()->handled()->create();
        $queries();
        $few = $queries();
        SiteMessage::factory()->handled()->count(4)->create();

        $this->assertSame($few, $queries());
    }

    /**
     * @param  array<string, string>  $filters
     * @return list<int>
     */
    private function ids(array $filters = []): array
    {
        return $this->getJson(self::URL.'?'.http_build_query($filters))->assertOk()->json('data.*.id');
    }

    private function signIn(User $user): void
    {
        Auth::forgetGuards();
        Once::flush();
        $this->actingAs($user, 'clerk');
    }
}
