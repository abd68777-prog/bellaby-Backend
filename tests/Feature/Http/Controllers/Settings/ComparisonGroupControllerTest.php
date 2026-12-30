<?php

namespace Tests\Feature\Http\Controllers\Settings;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\ComparisonGroupSet;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ComparisonGroupControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/comparison-groups';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return array<string, mixed>
     */
    private function input(array $groups, string $month = '2027-04'): array
    {
        return ['effective_month' => $month, 'groups' => $groups];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function groupsIn(string $month): array
    {
        return $this->getJson(self::URL."?month={$month}")->assertOk()->json('data');
    }

    public function test_only_kpi_manage_changes_them_and_scores_view_reads_them(): void
    {
        $input = $this->input([['name' => 'الكل', 'role_keys' => ['rep']]]);

        $this->actingAs(User::factory()->withRole(SystemRole::Monitoring)->create(), 'clerk');
        $this->getJson(self::URL)->assertOk();
        $this->putJson(self::URL, $input)->assertForbidden();

        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');
        $this->getJson(self::URL)->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->putJson(self::URL, $input)->assertUnauthorized();
    }

    public function test_it_starts_with_the_representatives_and_the_others(): void
    {
        [$reps, $others] = $this->groupsIn('2027-03');

        $this->assertSame(['المندوبون', '2026-01', ['rep'], [], []], [$reps['name'], $reps['effective_month'], $reps['role_keys'], $reps['user_ids'], $reps['users']]);
        $this->assertSame('الإداريون', $others['name']);
        $this->assertEqualsCanonicalizing(array_diff(array_column(SystemRole::rated(), 'value'), ['rep']), $others['role_keys']);
        $this->assertEquals(1, $others['agent_coefficient']);
        $this->assertSame([], $this->groupsIn('2025-12'));
    }

    public function test_a_save_replaces_all_the_groups_from_next_month(): void
    {
        [$reps, $others] = $this->groupsIn('2027-03');
        $user = User::factory()->withRole(SystemRole::Supervisor)->create();

        $saved = $this->putJson(self::URL, $this->input([
            ['id' => $others['id'], 'name' => 'المبيعات', 'role_keys' => ['sales_manager', 'agent'], 'user_ids' => [$user->id], 'agent_coefficient' => 1.15],
            ['id' => null, 'name' => 'المستودع', 'role_keys' => ['logistics']],
            ['name' => 'المكتب', 'role_keys' => ['supervisor'], 'user_ids' => []],
        ]))->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $others['id'])
            ->assertJsonPath('data.0.agent_coefficient', 1.15)
            ->assertJsonPath('data.0.user_ids', [$user->id])
            ->assertJsonPath('data.0.users', [['id' => $user->id, 'name' => $user->name]])
            ->assertJsonPath('data.1.effective_month', '2027-04')
            ->json('data');

        // This month stays as it began, the group left out included.
        $this->assertSame([$reps, $others], $this->groupsIn('2027-03'));
        $this->assertSame($saved, $this->groupsIn('2027-04'));
        $this->assertSame($saved, $this->groupsIn('2027-09'));
        $this->assertNotContains($reps['id'], array_column($saved, 'id'));
    }

    public function test_a_second_save_replaces_its_own_month_only_and_keeps_the_coefficient(): void
    {
        $id = $this->groupsIn('2027-03')[1]['id'];
        $this->putJson(self::URL, $this->input([['id' => $id, 'name' => 'يونيو', 'role_keys' => ['agent']]], '2027-06'))->assertOk();
        $this->putJson(self::URL, $this->input([['id' => $id, 'name' => 'نيسان', 'role_keys' => ['agent'], 'agent_coefficient' => 0.5]]))->assertOk();
        $this->putJson(self::URL, $this->input([['id' => $id, 'name' => 'أبريل', 'role_keys' => ['agent']]]))->assertOk()
            ->assertJsonPath('data.0.agent_coefficient', 0.5);

        $this->assertSame(['أبريل'], array_column($this->groupsIn('2027-05'), 'name'));
        $this->assertSame(['يونيو'], array_column($this->groupsIn('2027-06'), 'name'));
    }

    public function test_a_group_left_out_by_mistake_returns_as_it_was(): void
    {
        $user = User::factory()->withRole(SystemRole::It)->create();
        [$reps, $others] = $this->groupsIn('2027-03');
        $kept = ['id' => $others['id'], 'name' => 'الإداريون', 'role_keys' => ['it']];
        $this->putJson(self::URL, $this->input([
            ['id' => $reps['id'], 'name' => 'المندوبون', 'role_keys' => ['rep'], 'user_ids' => [$user->id], 'agent_coefficient' => 1.5], $kept,
        ]))->assertOk();

        $this->travelTo('2027-04-10 09:00:00');
        $user->forceFill(['deactivated_at' => now()])->save();
        $this->putJson(self::URL, $this->input([$kept], '2027-05'))->assertOk()->assertJsonCount(1, 'data');

        $this->putJson(self::URL, $this->input([
            ['id' => $reps['id'], 'name' => 'المندوبون', 'role_keys' => ['rep'], 'user_ids' => [$user->id]], $kept,
        ], '2027-05'))->assertOk()
            ->assertJsonPath('data.0.id', $reps['id'])
            ->assertJsonPath('data.0.user_ids', [$user->id])
            ->assertJsonPath('data.0.agent_coefficient', 1.5);
    }

    /**
     * @return array<string, array{list<array<string, mixed>>, string}>
     */
    public static function badGroups(): array
    {
        $reps = ['name' => 'أ', 'role_keys' => ['rep']];

        return [
            'no group' => [[], 'groups'],
            'nobody in it' => [[['name' => 'أ', 'role_keys' => [], 'user_ids' => []]], 'groups.0.role_keys'],
            'no name' => [[['role_keys' => ['rep']]], 'groups.0.name'],
            'a name twice' => [[$reps, ['name' => 'أ', 'role_keys' => ['it']]], 'groups.1.name'],
            'a role in two groups' => [[$reps, ['name' => 'ب', 'role_keys' => ['rep']]], 'groups.1.role_keys.0'],
            'the executive' => [[['name' => 'أ', 'role_keys' => ['executive']]], 'groups.0.role_keys.0'],
            'an unknown group' => [[['id' => 999_999, ...$reps]], 'groups.0.id'],
            'an unknown employee' => [[['name' => 'أ', 'user_ids' => [999_999]]], 'groups.0.user_ids.0'],
            'a coefficient too low' => [[[...$reps, 'agent_coefficient' => 0.49]], 'groups.0.agent_coefficient'],
            'a coefficient too high' => [[[...$reps, 'agent_coefficient' => 2.01]], 'groups.0.agent_coefficient'],
            'three decimals' => [[[...$reps, 'agent_coefficient' => 1.155]], 'groups.0.agent_coefficient'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     */
    #[DataProvider('badGroups')]
    public function test_it_refuses_wrong_groups(array $groups, string $field): void
    {
        $this->putJson(self::URL, $this->input($groups))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame(1, ComparisonGroupSet::query()->count());
    }

    public function test_it_refuses_a_month_that_has_begun(): void
    {
        $groups = [['name' => 'أ', 'role_keys' => ['rep']]];

        $this->putJson(self::URL, $this->input($groups, '2027-03'))->assertUnprocessable()->assertJsonValidationErrors(['effective_month' => 'الشهر التالي']);
        $this->getJson(self::URL.'?month=x')->assertUnprocessable()->assertJsonValidationErrors('month');
    }

    public function test_an_employee_joins_one_group_only_with_an_active_account_and_a_rated_role(): void
    {
        $custom = Role::query()->create(['name' => 'accountant', 'label' => 'محاسب', 'platform' => 'WEB', 'is_system' => false]);
        $unrated = User::factory()->create();
        $unrated->assignRole($custom);
        $left = User::factory()->withRole(SystemRole::It)->deactivated()->create();
        $executive = User::factory()->withRole(SystemRole::Executive)->create();
        $user = User::factory()->withRole(SystemRole::It)->create();

        $this->putJson(self::URL, $this->input([
            ['name' => 'أ', 'user_ids' => [$unrated->id, $left->id, $executive->id, $user->id]],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['groups.0.user_ids.0', 'groups.0.user_ids.1', 'groups.0.user_ids.2'])
            ->assertJsonMissingValidationErrors('groups.0.user_ids.3');
        $this->putJson(self::URL, $this->input([['name' => 'أ', 'user_ids' => [$user->id]], ['name' => 'ب', 'user_ids' => [$user->id]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('groups.1.user_ids.0');
    }

    public function test_a_member_whose_account_is_deactivated_does_not_block_the_next_save(): void
    {
        $user = User::factory()->withRole(SystemRole::It)->create();
        $group = ['name' => 'أ', 'user_ids' => [$user->id]];
        $this->putJson(self::URL, $this->input([$group]))->assertOk();
        $user->forceFill(['deactivated_at' => now()])->save();

        $this->putJson(self::URL, $this->input([[...$group, 'name' => 'ب']]))->assertOk()->assertJsonPath('data.0.user_ids', [$user->id]);
    }

    public function test_an_employee_named_in_a_group_is_not_compared_in_the_one_of_their_role(): void
    {
        [$named, $other] = User::factory()->withRole(SystemRole::Supervisor)->count(2)->create();
        $legal = User::factory()->withRole(SystemRole::Legal)->create();
        $this->putJson(self::URL, $this->input([
            ['name' => 'المكتب', 'role_keys' => ['supervisor']],
            ['name' => 'المبيعات', 'user_ids' => [$named->id]],
        ]))->assertOk();

        $set = ComparisonGroupSet::inForce('2027-04');
        $this->assertSame('المبيعات', $set->groupOf($named)?->name);
        $this->assertSame('المكتب', $set->groupOf($other)?->name);
        $this->assertNull($set->groupOf($legal));
        $this->assertNull($set->groupOf(User::factory()->withRole(SystemRole::Executive)->create()));
    }

    public function test_a_change_is_audited_once(): void
    {
        $id = $this->groupsIn('2027-03')[0]['id'];
        $input = $this->input([['id' => $id, 'name' => 'المندوبون', 'role_keys' => ['rep']]]);
        $this->putJson(self::URL, $input)->assertOk();
        $this->putJson(self::URL, $input)->assertOk();

        $entry = AuditLog::query()->where('action', AuditAction::ComparisonGroupUpdate)->sole();
        $this->assertCount(2, $entry->before['groups']);
        $this->assertSame([$id], array_column($entry->after['groups'], 'id'));
        $this->assertSame('2027-04', $entry->after['effective_month']);
    }

    public function test_the_queries_do_not_grow_with_the_groups(): void
    {
        $users = User::factory()->withRole(SystemRole::It)->count(4)->create();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->groupsIn('2027-04');

            return count(DB::getQueryLog());
        };

        $this->putJson(self::URL, $this->input([['name' => 'أ', 'user_ids' => [$users[0]->id]]]))->assertOk();
        $count();
        $one = $count();
        $this->putJson(self::URL, $this->input($users->map(fn (User $user): array => ['name' => "م{$user->id}", 'user_ids' => [$user->id]])->all()))->assertOk();

        $this->assertSame($one, $count());
    }
}
