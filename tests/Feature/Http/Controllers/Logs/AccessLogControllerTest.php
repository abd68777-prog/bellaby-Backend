<?php

namespace Tests\Feature\Http\Controllers\Logs;

use App\Enums\ConfidentialEntity;
use App\Enums\SystemRole;
use App\Models\AccessLog;
use App\Models\EmploymentContract;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessLogControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/access-logs';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_only_those_who_may_see_the_log_do(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();

        $this->signIn(SystemRole::Legal);
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_opening_an_employees_contract_shows_in_the_log(): void
    {
        $employee = User::factory()->withRole(SystemRole::Logistics)->create(['name' => 'سامر']);
        EmploymentContract::factory()->for($employee)->create();
        $accountant = $this->signIn(SystemRole::Accounting);
        $this->getJson("/api/v1/users/{$employee->id}/profile")->assertOk();

        $this->signIn(SystemRole::Executive);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data', [[
            'id' => AccessLog::query()->sole()->id,
            'user' => ['id' => $accountant->id, 'name' => $accountant->name],
            'entity_type' => 'contract',
            'entity_id' => $employee->id,
            'entity_title' => 'سامر',
            'viewed_at' => '2027-03-10T09:00:00Z',
        ]]);
    }

    /**
     * @param  array<string, ?string>  $titles
     */
    #[DataProvider('viewers')]
    public function test_a_title_is_told_only_to_who_may_open_the_file(SystemRole $role, array $titles): void
    {
        foreach (ConfidentialEntity::cases() as $kind) {
            $this->recordView($kind);
        }

        $this->signIn($role);

        $this->assertEquals($titles, array_column($this->getJson(self::URL)->assertOk()->json('data'), 'entity_title', 'entity_type'));
    }

    /**
     * @return array<string, array{SystemRole, array<string, ?string>}>
     */
    public static function viewers(): array
    {
        return [
            'the executive' => [SystemRole::Executive, ['investigation' => 'سر', 'dispute' => 'سر', 'legal_document' => 'سر', 'contract' => 'سر']],
            'monitoring' => [SystemRole::Monitoring, ['investigation' => 'سر', 'dispute' => null, 'legal_document' => null, 'contract' => null]],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_the_log_goes_from_the_newest_and_is_filtered(string $query, array $expected): void
    {
        $reader = User::factory()->create();
        // The last second of the 8th in Damascus.
        $this->travelTo('2027-03-08 20:59:59');
        $views = ['old' => $this->recordView(ConfidentialEntity::Dispute, 5)];
        $this->travelTo('2027-03-10 09:00:00');
        $views['mine'] = $this->recordView(ConfidentialEntity::Investigation, 5, $reader);
        $views['other'] = $this->recordView(ConfidentialEntity::Dispute, 6);
        $this->signIn(SystemRole::Executive);

        $this->getJson(self::URL.'?'.str_replace('{reader}', (string) $reader->id, $query))
            ->assertOk()
            ->assertJsonPath('data.*.id', array_map(fn (string $name): int => $views[$name]->id, $expected));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'all' => ['', ['other', 'mine', 'old']],
            'user' => ['user_id={reader}', ['mine']],
            'kind of file' => ['entity_type=dispute', ['other', 'old']],
            'one file' => ['entity_type=dispute&entity_id=5', ['old']],
            'until a day' => ['to=2027-03-08', ['old']],
            'from a day' => ['from=2027-03-09', ['other', 'mine']],
        ];
    }

    public function test_an_invalid_filter_receives_a_422(): void
    {
        $this->signIn(SystemRole::Executive);

        $this->getJson(self::URL.'?entity_type=visit&entity_id=x&user_id=x&to=today')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['entity_type', 'entity_id', 'user_id', 'to']);
    }

    public function test_the_list_takes_as_many_queries_however_long_it_is(): void
    {
        $monitoring = $this->signIn(SystemRole::Monitoring);
        $count = function () use ($monitoring): int {
            // As a new request would find them.
            Auth::forgetGuards();
            Once::flush();
            $this->actingAs(User::query()->findOrFail($monitoring->id), 'clerk');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $recordOfEachKind = function (): void {
            foreach (ConfidentialEntity::cases() as $kind) {
                $this->recordView($kind);
            }
        };
        $recordOfEachKind();
        $count();
        $short = $count();

        $recordOfEachKind();
        $recordOfEachKind();

        $this->assertSame($short, $count());
    }

    private function signIn(SystemRole $role): User
    {
        Auth::forgetGuards();
        $user = User::factory()->withRole($role)->create();
        $this->actingAs($user, 'clerk');

        return $user;
    }

    private function recordView(ConfidentialEntity $kind, int $id = 1, ?User $reader = null): AccessLog
    {
        return AccessLog::query()->create([
            'user_id' => ($reader ?? User::factory()->create())->id,
            'entity_type' => $kind,
            'entity_id' => $id,
            'entity_title' => 'سر',
        ]);
    }
}
