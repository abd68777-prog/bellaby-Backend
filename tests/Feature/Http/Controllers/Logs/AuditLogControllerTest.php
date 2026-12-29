<?php

namespace Tests\Feature\Http\Controllers\Logs;

use App\Enums\AuditAction;
use App\Enums\AuditEntity;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuditLogControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/audit-logs';

    private User $monitoring;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->monitoring = User::factory()->withRole(SystemRole::Monitoring)->create(['name' => 'هالة']);
        $this->actingAs($this->monitoring, 'clerk');
    }

    public function test_only_those_who_may_see_the_log_do(): void
    {
        Auth::forgetGuards();

        foreach (['', '/actions'] as $path) {
            $this->getJson(self::URL.$path)->assertUnauthorized();
        }

        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');

        foreach (['', '/actions'] as $path) {
            $this->getJson(self::URL.$path)->assertForbidden();
        }
    }

    public function test_the_log_goes_from_the_newest_and_tells_who_did_it_for_whom(): void
    {
        $delegator = User::factory()->create(['name' => 'ليلى']);
        $decided = $this->record(AuditAction::VisitDecide, 5, [
            'user_id' => $this->monitoring->id,
            'on_behalf_of_id' => $delegator->id,
            'before' => ['verification_status' => 'FLAGGED'],
            'after' => ['verification_status' => 'CONFIRMED'],
            'ip' => '10.0.0.7',
        ]);
        $this->travel(1)->minutes();
        // Done by the system itself.
        $automatic = $this->record(AuditAction::TransferCancel, 9);

        $response = $this->getJson(self::URL)->assertOk();

        $response->assertJsonPath('data.0.id', $automatic->id)
            ->assertJsonPath('data.0.user', null)
            ->assertJsonPath('data.0.ip', null)
            ->assertJsonPath('data.1', [
                'id' => $decided->id,
                'user' => ['id' => $this->monitoring->id, 'name' => 'هالة'],
                'on_behalf_of' => ['id' => $delegator->id, 'name' => 'ليلى'],
                'action' => 'visit.decide',
                'entity_type' => 'visit',
                'entity_id' => 5,
                'changes' => ['before' => ['verification_status' => 'FLAGGED'], 'after' => ['verification_status' => 'CONFIRMED']],
                'ip' => '10.0.0.7',
                'created_at' => '2027-03-10T09:00:00Z',
            ]);
        $this->assertStringContainsString('"changes":{"before":{},"after":{}}', (string) $response->getContent());
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_the_log_is_filtered(string $query, array $expected): void
    {
        $logs = [
            'visit' => $this->record(AuditAction::VisitDecide, 5, ['user_id' => $this->monitoring->id]),
            'other visit' => $this->record(AuditAction::VisitDecide, 6),
            'transfer' => $this->record(AuditAction::TransferCreate, 5),
        ];
        // The last minute of the 8th in Damascus.
        $this->travelTo('2027-03-08 20:59:59');
        $logs['old'] = $this->record(AuditAction::TransferCancel, 7);
        $this->travelTo('2027-03-10 09:00:00');

        $ids = $this->getJson(self::URL.'?'.str_replace('{me}', (string) $this->monitoring->id, $query))->assertOk()->json('data.*.id');

        $this->assertEqualsCanonicalizing(array_map(fn (string $name): int => $logs[$name]->id, $expected), $ids);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'user' => ['user_id={me}', ['visit']],
            'kind of record' => ['entity_type=transfer', ['transfer', 'old']],
            'one record' => ['entity_type=visit&entity_id=5', ['visit']],
            'action' => ['action=visit.decide', ['visit', 'other visit']],
            'period' => ['from=2027-03-08&to=2027-03-08', ['old']],
            'after a day' => ['from=2027-03-09', ['visit', 'other visit', 'transfer']],
        ];
    }

    public function test_an_invalid_filter_receives_a_422(): void
    {
        $this->getJson(self::URL.'?action=visit.fly&entity_type=ghost&entity_id=x&user_id=x&from=today')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['action', 'entity_type', 'entity_id', 'user_id', 'from']);
    }

    public function test_what_the_log_records_is_listed_with_labels(): void
    {
        $this->getJson(self::URL.'/actions')->assertOk()
            ->assertJsonCount(count(AuditAction::cases()), 'data.actions')
            ->assertJsonCount(count(AuditEntity::cases()), 'data.entity_types')
            ->assertJsonPath('data.actions.0', ['value' => 'user.create', 'label' => 'إنشاء حساب'])
            ->assertJsonPath('data.entity_types.0', ['value' => 'user', 'label' => 'مستخدم']);
    }

    public function test_the_list_takes_as_many_queries_however_long_it_is(): void
    {
        $record = fn () => $this->record(AuditAction::VisitDecide, 5, ['user_id' => User::factory()->create()->id, 'on_behalf_of_id' => User::factory()->create()->id]);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $record();
        $count();
        $short = $count();

        $record();
        $record();

        $this->assertSame($short, $count());
        $this->getJson(self::URL.'?per_page=2')->assertJsonCount(2, 'data')->assertJsonPath('meta.last_page', 2);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function record(AuditAction $action, int $entityId, array $attributes = []): AuditLog
    {
        return AuditLog::query()->create(['action' => $action, 'entity_type' => $action->entity(), 'entity_id' => $entityId, ...$attributes]);
    }
}
