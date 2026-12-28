<?php

namespace Tests\Feature\Http\Controllers\Roles;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/roles';

    private User $it;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->it = User::factory()->withRole(SystemRole::It)->create();
        $this->actingAs($this->it, 'clerk');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function input(array $changes = []): array
    {
        return ['name' => 'مدقق داخلي', 'platform' => 'WEB', 'permissions' => ['audit.view', 'stock_counts.approve'], ...$changes];
    }

    private function customRole(string ...$permissions): Role
    {
        return Role::query()->create(['name' => 'auditor', 'label' => 'Auditor', 'platform' => UserType::Web])->syncPermissions($permissions);
    }

    private function systemRole(SystemRole $role): Role
    {
        return Role::query()->where('name', $role->value)->firstOrFail();
    }

    private function url(Role $role): string
    {
        return self::URL.'/'.$role->id;
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $role = $this->customRole();
        $this->actingAs(User::factory()->withRole(SystemRole::Legal)->create(), 'clerk');

        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, $this->input())->assertForbidden();
        $this->putJson($this->url($role), $this->input())->assertForbidden();
        $this->deleteJson($this->url($role))->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->deleteJson($this->url($role))->assertUnauthorized();
    }

    public function test_the_roles_are_listed_with_their_users_and_permissions(): void
    {
        $custom = $this->customRole('audit.view');

        $response = $this->getJson(self::URL)->assertOk()
            ->assertJsonCount(13, 'data')
            ->assertJsonPath('data.0.key', 'executive')
            ->assertJsonPath('data.9.key', 'it')
            ->assertJsonPath('data.9.users_count', 1)
            ->assertJsonPath('data.12.id', $custom->id)
            ->assertJsonPath('data.12.is_system', false)
            ->assertJsonPath('data.12.permissions', ['audit.view'])
            ->assertJsonPath('data.12.delegable_permissions', []);

        $this->assertContains('stock_counts.approve', $response->json('data.0.delegable_permissions'));
    }

    public function test_the_list_is_loaded_without_a_query_per_role(): void
    {
        $this->getJson(self::URL);

        $this->expectsDatabaseQueryCount(2);
        $this->getJson(self::URL)->assertOk();
    }

    public function test_a_role_is_created_and_works_at_once_with_a_201(): void
    {
        $id = $this->postJson(self::URL, $this->input(['job_description' => 'يراجع السجلات']))->assertCreated()
            ->assertJsonPath('data.name', 'مدقق داخلي')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.users_count', 0)
            ->assertJsonPath('data.job_description', 'يراجع السجلات')
            ->assertJsonPath('data.permissions', ['audit.view', 'stock_counts.approve'])
            ->assertJsonPath('data.delegable_permissions', ['stock_counts.approve'])
            ->json('data.id');

        $role = Role::query()->findOrFail($id);
        $this->assertMatchesRegularExpression('/\A[a-z][a-z0-9_]{2,40}\z/', $role->name);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::RoleCreate, 'entity_id' => $id, 'user_id' => $this->it->id]);
        $this->assertTrue(User::factory()->create()->assignRole($role)->checkPermissionTo('audit.view'));
    }

    public function test_a_generated_key_is_free_and_a_sent_one_is_kept(): void
    {
        $this->postJson(self::URL, $this->input(['name' => 'Auditor']))->assertCreated()->assertJsonPath('data.key', 'auditor');
        $this->postJson(self::URL, $this->input(['name' => 'Auditor!']))->assertCreated()->assertJsonPath('data.key', 'auditor_2');
        $this->postJson(self::URL, $this->input(['name' => '12']))->assertCreated()->assertJsonPath('data.key', 'role_12');
        $this->postJson(self::URL, $this->input(['name' => '؟']))->assertCreated()->assertJsonPath('data.key', 'role');
        $this->postJson(self::URL, $this->input(['key' => 'inner_audit']))->assertCreated()->assertJsonPath('data.key', 'inner_audit');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongInputs(): array
    {
        return [
            'no name' => [['name' => ''], 'name'],
            'long name' => [['name' => str_repeat('x', 61)], 'name'],
            'name of another role' => [['name' => 'القانوني'], 'name'],
            'unknown platform' => [['platform' => 'IOS'], 'platform'],
            'no permissions list' => [['permissions' => null], 'permissions'],
            'unknown permission' => [['permissions' => ['everything.manage']], 'permissions.0'],
            'wrong key' => [['key' => 'Auditor'], 'key'],
            'taken key' => [['key' => 'legal'], 'key'],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('wrongInputs')]
    public function test_a_wrong_input_receives_a_422(array $changes, string $field): void
    {
        $this->postJson(self::URL, $this->input($changes))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->putJson($this->url($this->customRole()), $this->input($changes))->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertSame(13, Role::query()->count());
    }

    public function test_an_update_reaches_the_roles_users_at_once_and_is_logged(): void
    {
        $role = $this->customRole('audit.view');
        $user = User::factory()->create()->assignRole($role);

        $this->putJson($this->url($role), $this->input(['name' => 'Auditor', 'permissions' => ['stock_counts.approve']]))->assertOk()
            ->assertJsonPath('data.key', 'auditor')
            ->assertJsonPath('data.users_count', 1)
            ->assertJsonPath('data.permissions', ['stock_counts.approve']);

        $user = User::query()->findOrFail($user->id);
        $this->assertFalse($user->checkPermissionTo('audit.view'));
        $this->assertTrue($user->checkPermissionTo('stock_counts.approve'));

        $log = AuditLog::query()->sole();
        $this->assertSame(AuditAction::RoleUpdate, $log->action);
        $this->assertSame(['permissions' => ['audit.view']], $log->before);
        $this->assertSame(['permissions' => ['stock_counts.approve']], $log->after);
    }

    public function test_the_platform_of_a_role_in_use_receives_a_409(): void
    {
        $role = $this->customRole();
        $input = $this->input(['platform' => 'REP', 'permissions' => []]);
        $user = User::factory()->deactivated()->create()->assignRole($role);

        $this->putJson($this->url($role), $input)->assertConflict()->assertJsonPath('code', 'role_in_use');

        $user->syncRoles([]);
        $this->putJson($this->url($role), $input)->assertOk()->assertJsonPath('data.platform', 'REP');
    }

    public function test_only_the_job_description_of_a_system_role_changes(): void
    {
        $legal = $this->systemRole(SystemRole::Legal);
        $same = ['name' => 'القانوني', 'platform' => 'WEB', 'key' => 'legal', 'permissions' => array_reverse($legal->permissions->pluck('name')->all())];

        $this->putJson($this->url($legal), [...$same, 'job_description' => 'متابعة العقود'])->assertOk()->assertJsonPath('data.job_description', 'متابعة العقود');
        $this->putJson($this->url($legal), ['job_description' => null])->assertOk()->assertJsonPath('data.job_description', null);

        foreach ([['name' => 'محامي'], ['platform' => 'REP'], ['key' => 'lawyer'], ['permissions' => ['audit.view']], ['permissions' => []]] as $change) {
            $this->putJson($this->url($legal), [...$same, ...$change, 'job_description' => 'x'])->assertConflict()->assertJsonPath('code', 'system_role_locked');
        }

        $this->assertNull($legal->refresh()->job_description);
    }

    public function test_an_unused_role_is_deleted_and_logged_with_a_204(): void
    {
        $role = $this->customRole('audit.view');

        $this->deleteJson($this->url($role))->assertNoContent();

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $log = AuditLog::query()->sole();
        $this->assertSame([AuditAction::RoleDelete, $role->id], [$log->action, $log->entity_id]);
        $this->assertSame(['audit.view'], $log->before['permissions'] ?? null);
    }

    public function test_a_role_in_use_or_of_the_system_is_not_deleted_with_a_409(): void
    {
        $role = $this->customRole();
        User::factory()->deactivated()->create()->assignRole($role);

        $this->deleteJson($this->url($role))->assertConflict()->assertJsonPath('code', 'role_in_use');
        $this->deleteJson($this->url($this->systemRole(SystemRole::Agent)))->assertConflict()->assertJsonPath('code', 'system_role_locked');

        $this->assertSame(13, Role::query()->count());
    }

    public function test_an_unknown_role_receives_a_404(): void
    {
        $this->putJson(self::URL.'/999999', $this->input())->assertNotFound();
        $this->deleteJson(self::URL.'/999999')->assertNotFound();
        $this->deleteJson(self::URL.'/abc')->assertNotFound();
    }
}
