<?php

namespace Tests\Feature\Http\Controllers\Delegations;

use App\Enums\AuditAction;
use App\Enums\Department;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Delegation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class DelegationControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/delegations';

    private User $executive;

    private User $head;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        // 10:00 in Damascus.
        $this->travelTo(CarbonImmutable::parse('2026-11-25T07:00:00Z'));
        $this->executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->head = $this->departmentHead();
        $this->actingAs($this->executive, 'clerk');
    }

    private function departmentHead(): User
    {
        return User::factory()->withRole(SystemRole::Logistics)->create(['is_department_head' => true, 'department' => Department::cases()[0]]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return TestResponse<Response>
     */
    private function grant(array $changes = []): TestResponse
    {
        return $this->postJson(self::URL, ['delegate_id' => $this->head->id, 'from' => '2026-11-25', 'to' => '2026-11-27', ...$changes]);
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $delegation = Delegation::factory()->create();
        $this->actingAs($this->head, 'clerk');

        $this->getJson(self::URL)->assertForbidden();
        $this->grant()->assertForbidden();
        $this->postJson(self::URL."/{$delegation->id}/end")->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->grant()->assertUnauthorized();
        $this->postJson(self::URL."/{$delegation->id}/end")->assertUnauthorized();
        $this->getJson(self::URL.'/scope')->assertUnauthorized();
    }

    public function test_the_scope_lists_what_is_passed_on_and_what_is_not(): void
    {
        $data = $this->getJson(self::URL.'/scope')->assertOk()->json('data');

        $this->assertEqualsCanonicalizing([
            'batches.unsuspend', 'deliveries.approve', 'leaves.approve', 'periodic_reports.decide',
            'plans.approve', 'returns.decide', 'stock_counts.approve', 'tasks.resolve_overdue',
        ], array_column($data['included'], 'key'));
        $this->assertCount(98, $data['excluded']);
        $this->assertContains('delegations.manage', array_column($data['excluded'], 'key'));
    }

    public function test_a_delegation_is_granted_and_logged_with_a_201(): void
    {
        $id = $this->grant()->assertCreated()
            ->assertJsonPath('data.delegate.id', $this->head->id)
            ->assertJsonPath('data.created_by.id', $this->executive->id)
            ->assertJsonPath('data.from', '2026-11-25')
            ->assertJsonPath('data.to', '2026-11-27')
            ->assertJsonPath('data.ended_at', null)
            ->assertJsonPath('data.is_current', true)
            ->json('data.id');

        $log = AuditLog::query()->sole();
        $this->assertSame([AuditAction::DelegationCreate, $id], [$log->action, $log->entity_id]);
    }

    public function test_the_delegate_gets_only_the_delegable_permissions_for_the_period(): void
    {
        $this->grant(['from' => '2026-11-26'])->assertCreated()->assertJsonPath('data.is_current', false);
        $this->assertFalse($this->head->checkPermissionTo('stock_counts.approve'));

        $this->travel(1)->days();
        $this->assertTrue($this->head->checkPermissionTo('stock_counts.approve'));
        $this->assertTrue($this->head->can('deliveries.approve'));
        $this->assertFalse($this->head->checkPermissionTo('delegations.manage'));
        $this->assertFalse($this->head->checkPermissionTo('settings.manage'));
        $this->assertSame($this->executive->id, $this->head->actingOnBehalfOf('stock_counts.approve')?->id);
        // Their own role grants it.
        $this->assertNull($this->head->actingOnBehalfOf('transfers.create'));
        $this->assertNull($this->head->actingOnBehalfOf('settings.manage'));

        $this->travel(2)->days();
        $this->assertFalse($this->head->checkPermissionTo('stock_counts.approve'));
    }

    public function test_a_closed_delegators_account_passes_nothing_on(): void
    {
        $this->grant()->assertCreated();

        $this->executive->forceFill(['deactivated_at' => now()])->save();

        $this->assertFalse($this->head->checkPermissionTo('stock_counts.approve'));
    }

    public function test_both_sides_see_the_delegation_on_their_own_account(): void
    {
        $id = $this->grant()->assertCreated()->json('data.id');

        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.granted_delegation.id', $id)
            ->assertJsonPath('data.granted_delegation.delegate.id', $this->head->id)
            ->assertJsonPath('data.granted_delegation.is_current', true)
            ->assertJsonPath('data.active_delegation', null);

        $me = $this->actingAs($this->head, 'clerk')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.active_delegation.id', $id)
            ->assertJsonPath('data.active_delegation.delegator.id', $this->executive->id)
            ->assertJsonPath('data.granted_delegation', null);
        $this->assertContains('stock_counts.approve', $me->json('data.permissions'));
        $this->assertNotContains('delegations.manage', $me->json('data.permissions'));
    }

    public function test_a_delegate_receives_a_403_on_what_is_not_delegated(): void
    {
        $this->grant()->assertCreated();
        $this->actingAs($this->head, 'clerk');

        $this->getJson(self::URL)->assertForbidden();
        $this->getJson('/api/v1/roles')->assertForbidden();
    }

    public function test_the_periods_of_one_person_never_overlap(): void
    {
        $this->grant()->assertCreated();
        $other = $this->departmentHead();

        $this->grant(['delegate_id' => $other->id, 'from' => '2026-11-27', 'to' => '2026-11-30'])
            ->assertConflict()->assertJsonPath('code', 'delegation_overlap');
        $this->grant(['delegate_id' => $other->id, 'from' => '2026-11-28', 'to' => '2026-11-30'])->assertCreated();

        // Nor does one person act for two.
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
        $this->grant()->assertConflict();

        $this->assertDatabaseCount('delegations', 2);
    }

    public function test_an_ended_delegation_stops_at_once_and_frees_its_period(): void
    {
        $id = $this->grant()->assertCreated()->json('data.id');

        $this->postJson(self::URL."/{$id}/end")->assertOk()
            ->assertJsonPath('data.ended_at', now()->toJSON())
            ->assertJsonPath('data.is_current', false);
        $this->assertFalse($this->head->checkPermissionTo('stock_counts.approve'));

        $this->travel(1)->hours();
        $this->postJson(self::URL."/{$id}/end")->assertOk()->assertJsonPath('data.ended_at', now()->subHour()->toJSON());
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::DelegationEnd)->count());

        $this->grant()->assertCreated();
    }

    public function test_a_delegation_that_is_over_is_left_as_it_is(): void
    {
        $delegation = Delegation::factory()->create(['starts_on' => '2026-11-01', 'ends_on' => '2026-11-10']);

        $this->postJson(self::URL."/{$delegation->id}/end")->assertOk()->assertJsonPath('data.ended_at', null);
        $this->postJson(self::URL.'/999999/end')->assertNotFound();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_the_delegations_are_listed_latest_first(): void
    {
        $old = Delegation::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-10-05']);
        $current = Delegation::factory()->create();

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.id', [$current->id, $old->id])
            ->assertJsonPath('data.0.is_current', true)
            ->assertJsonPath('data.1.is_current', false);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongInputs(): array
    {
        return [
            'no delegate' => [['delegate_id' => null], 'delegate_id'],
            'unknown delegate' => [['delegate_id' => 999999], 'delegate_id'],
            'past start' => [['from' => '2026-11-24'], 'from'],
            'wrong date' => [['from' => '25/11/2026'], 'from'],
            'end before start' => [['to' => '2026-11-24'], 'to'],
            'no end' => [['to' => null], 'to'],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('wrongInputs')]
    public function test_a_wrong_input_receives_a_422(array $changes, string $field): void
    {
        $this->grant($changes)->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('delegations', 0);
    }

    public function test_only_an_active_department_head_other_than_oneself_is_a_delegate(): void
    {
        $member = User::factory()->withRole(SystemRole::Logistics)->create();
        $closed = $this->departmentHead();
        $closed->forceFill(['deactivated_at' => now()])->save();
        $this->executive->update(['is_department_head' => true, 'department' => Department::cases()[0]]);

        foreach ([$member, $closed, $this->executive] as $user) {
            $this->grant(['delegate_id' => $user->id])->assertUnprocessable()->assertJsonValidationErrors('delegate_id');
        }
    }
}
