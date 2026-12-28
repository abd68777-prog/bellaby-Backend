<?php

namespace Tests\Feature\Http\Controllers\Users;

use App\Enums\AuditAction;
use App\Enums\Department;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Governorate;
use App\Models\Role;
use App\Models\Upload;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/users';

    private User $it;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->it = $this->signIn(SystemRole::It);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function signIn(SystemRole $role, array $attributes = []): User
    {
        $user = User::factory()->withRole($role)->create(['name' => 'Viewer', ...$attributes]);
        $this->actingAs($user, 'clerk');

        return $user;
    }

    private function roleId(SystemRole $role): int
    {
        return Role::findByName($role->value)->id;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function webInput(array $changes = []): array
    {
        return ['name' => 'Amal', 'type' => 'WEB', 'email' => 'amal@example.com', 'role_id' => $this->roleId(SystemRole::Logistics), ...$changes];
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $user = User::factory()->create();
        $this->signIn(SystemRole::Legal);

        $this->getJson(self::URL)->assertForbidden();
        $this->getJson(self::URL.'/'.$user->id)->assertForbidden();
        $this->postJson(self::URL, $this->webInput())->assertForbidden();
        $this->patchJson(self::URL.'/'.$user->id, ['name' => 'X'])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/options')->assertUnauthorized();
    }

    public function test_it_receives_everyone_by_name(): void
    {
        $rep = User::factory()->rep()->withRole(SystemRole::Rep)->create(['name' => 'Zain']);
        Device::factory()->for($rep)->revoked()->create(['name' => 'Old phone']);
        Device::factory()->for($rep)->create(['name' => 'New phone']);
        $web = User::factory()->withRole(SystemRole::Legal)->create(['name' => 'Amal']);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.id', [$web->id, $this->it->id, $rep->id])
            ->assertJsonPath('data.0.device', null)
            ->assertJsonPath('data.2.device.device_name', 'New phone');
    }

    public function test_a_supervisor_receives_the_representatives_of_their_governorates_only(): void
    {
        [$aleppo, $homs] = Governorate::factory()->count(2)->create()->all();
        $mine = User::factory()->rep()->withRole(SystemRole::Rep)->hasAttached($aleppo)->create();
        $other = User::factory()->rep()->withRole(SystemRole::Rep)->hasAttached($homs)->create();
        $web = User::factory()->withRole(SystemRole::Legal)->hasAttached($aleppo)->create();
        $supervisor = User::factory()->withRole(SystemRole::Supervisor)->hasAttached($aleppo)->create();
        $this->actingAs($supervisor, 'clerk');

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.id', [$mine->id]);
        $this->getJson(self::URL.'/'.$mine->id)->assertOk();
        $this->getJson(self::URL.'/'.$other->id)->assertNotFound();
        $this->getJson(self::URL.'/'.$web->id)->assertNotFound();
    }

    public function test_a_holder_of_the_attendance_permission_opens_representatives_only(): void
    {
        $rep = User::factory()->rep()->withRole(SystemRole::Rep)->create();
        $this->signIn(SystemRole::Accounting);

        $this->getJson(self::URL.'/'.$rep->id)->assertOk();
        $this->getJson(self::URL.'/'.$this->it->id)->assertNotFound();
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_an_unknown_user_receives_a_404(): void
    {
        $this->getJson(self::URL.'/999999')->assertNotFound();
        $this->getJson(self::URL.'/'.$this->it->id.'x')->assertNotFound();
        $this->patchJson(self::URL.'/999999', ['name' => 'X'])->assertNotFound();
    }

    public function test_the_filters_narrow_the_list(): void
    {
        $agent = Agent::factory()->create();
        $governorate = Governorate::factory()->create();
        $rep = User::factory()->rep()->withRole(SystemRole::Rep)->hasAttached($governorate)->create([
            'name' => 'Rep', 'phone' => '+963944123456', 'manager_id' => $this->it->id,
        ]);
        $agentUser = User::factory()->withRole(SystemRole::Agent)->create(['name' => 'Agent', 'agent_id' => $agent->id]);
        $former = User::factory()->withRole(SystemRole::Legal)->deactivated()->create(['name' => 'Former', 'department' => Department::Legal]);

        $expected = [
            'q=94412' => [$rep],
            'type=REP' => [$rep],
            'role_id='.$this->roleId(SystemRole::Legal) => [$former],
            'role_key=rep&role_key=agent' => [$agentUser, $rep],
            'department=LEGAL' => [$former],
            'agent_id='.$agent->id => [$agentUser],
            'is_active=false' => [$former],
            'is_active=true' => [$agentUser, $rep, $this->it],
            'governorate_id='.$governorate->id => [$rep],
            'manager_id='.$this->it->id => [$rep],
            'include=today&include=location&type=REP' => [$rep],
        ];

        foreach ($expected as $query => $users) {
            $this->assertSame(array_column($users, 'id'), $this->getJson(self::URL.'?'.$query)->assertOk()->json('data.*.id'), $query);
        }
    }

    public function test_the_list_is_loaded_without_a_query_per_user(): void
    {
        User::factory()->count(5)->rep()->withRole(SystemRole::Rep)->has(Device::factory())->create(['manager_id' => $this->it->id]);
        $this->getJson(self::URL);

        $this->expectsDatabaseQueryCount(6);
        $this->getJson(self::URL)->assertJsonCount(6, 'data');
    }

    public function test_a_web_account_is_created_and_logged_with_a_201(): void
    {
        Storage::fake('local');
        $governorates = Governorate::factory()->count(2)->create();
        $photo = Upload::factory()->for($this->it)->create(['purpose' => UploadPurpose::UserPhoto]);

        $id = $this->postJson(self::URL, $this->webInput([
            'email' => 'Amal@Example.com',
            'department' => 'LOGISTICS',
            'is_department_head' => true,
            'manager_id' => $this->it->id,
            'governorate_ids' => $governorates->modelKeys(),
            'photo_upload_id' => $photo->id,
        ]))->assertCreated()
            ->assertJsonPath('data.email', 'amal@example.com')
            ->assertJsonPath('data.role.key', 'logistics')
            ->assertJsonPath('data.manager.id', $this->it->id)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonCount(2, 'data.governorates')
            ->json('data.id');

        $log = AuditLog::query()->sole();
        $this->assertSame([AuditAction::UserCreate, $id, $this->it->id], [$log->action, $log->entity_id, $log->user_id]);
        $this->assertSame('logistics', $log->after['role'] ?? null);

        $this->actingAs(User::query()->findOrFail($id), 'clerk')->getJson('/api/v1/me')->assertOk();
        $this->assertNotNull($this->getJson('/api/v1/me')->json('data.photo_url'));
    }

    public function test_a_representative_is_created_with_a_phone(): void
    {
        $input = ['name' => 'Omar', 'type' => 'REP', 'role_id' => $this->roleId(SystemRole::Rep)];

        $this->postJson(self::URL, $input)->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson(self::URL, [...$input, 'phone' => '+963944123456'])->assertCreated()->assertJsonPath('data.phone', '+963944123456');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongInputs(): array
    {
        return [
            'no name' => [['name' => ''], 'name'],
            'no role' => [['role_id' => null], 'role_id'],
            'unknown role' => [['role_id' => 999999], 'role_id'],
            'web without email' => [['email' => null], 'email'],
            'wrong email' => [['email' => 'amal'], 'email'],
            'local phone' => [['phone' => '0944123456'], 'phone'],
            'head without department' => [['is_department_head' => true], 'department'],
            'unknown manager' => [['manager_id' => 999999], 'manager_id'],
            'unknown agent' => [['agent_id' => 999999], 'agent_id'],
            'unknown governorate' => [['governorate_ids' => [999999]], 'governorate_ids.0'],
            'unknown photo' => [['photo_upload_id' => '019364a0-0000-7000-8000-000000000000'], 'photo_upload_id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('wrongInputs')]
    public function test_a_wrong_input_receives_a_422(array $changes, string $field): void
    {
        $this->postJson(self::URL, $this->webInput($changes))->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_file_of_another_purpose_or_another_user_is_no_photo(): void
    {
        $uploads = [
            Upload::factory()->for($this->it)->create(),
            Upload::factory()->create(['purpose' => UploadPurpose::UserPhoto]),
        ];

        foreach ($uploads as $upload) {
            $this->postJson(self::URL, $this->webInput(['photo_upload_id' => $upload->id]))
                ->assertUnprocessable()->assertJsonValidationErrors('photo_upload_id');
        }
    }

    public function test_a_role_of_the_other_platform_receives_a_422(): void
    {
        $this->postJson(self::URL, $this->webInput(['role_id' => $this->roleId(SystemRole::Rep)]))
            ->assertUnprocessable()->assertJsonPath('code', 'role_platform_mismatch');
        $this->patchJson(self::URL.'/'.$this->it->id, ['role_id' => $this->roleId(SystemRole::Rep)])
            ->assertUnprocessable()->assertJsonPath('code', 'role_platform_mismatch');
    }

    public function test_a_taken_email_or_phone_receives_a_422(): void
    {
        $other = User::factory()->rep()->create(['email' => 'amal@example.com']);

        $this->postJson(self::URL, $this->webInput())->assertUnprocessable()->assertJsonPath('code', 'email_taken');
        $this->postJson(self::URL, $this->webInput(['email' => 'new@example.com', 'phone' => $other->phone]))
            ->assertUnprocessable()->assertJsonPath('code', 'phone_taken');
        $this->patchJson(self::URL.'/'.$this->it->id, ['email' => 'AMAL@example.com'])
            ->assertUnprocessable()->assertJsonPath('code', 'email_taken');
    }

    public function test_an_update_changes_the_sent_fields_only_and_is_logged(): void
    {
        $user = User::factory()->withRole(SystemRole::Legal)->create(['name' => 'Old', 'email' => 'amal@example.com', 'department' => Department::Legal]);

        $this->patchJson(self::URL.'/'.$user->id, ['name' => 'New', 'email' => 'amal@example.com', 'role_id' => $this->roleId(SystemRole::Monitoring)])->assertOk()
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('data.role.key', 'monitoring')
            ->assertJsonPath('data.department', 'LEGAL');

        $log = AuditLog::query()->sole();
        $this->assertSame(AuditAction::UserUpdate, $log->action);
        $this->assertEqualsCanonicalizing(['name' => 'Old', 'role' => 'legal'], $log->before);
        $this->assertEqualsCanonicalizing(['name' => 'New', 'role' => 'monitoring'], $log->after);
    }

    public function test_an_update_cannot_leave_an_account_without_what_it_needs(): void
    {
        $head = User::factory()->withRole(SystemRole::Legal)->create(['department' => Department::Legal, 'is_department_head' => true]);

        $this->patchJson(self::URL.'/'.$head->id, ['department' => null])->assertUnprocessable()->assertJsonValidationErrors('department');
        $this->patchJson(self::URL.'/'.$head->id, ['email' => null])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_nobody_is_managed_by_themselves_or_their_team(): void
    {
        $manager = User::factory()->withRole(SystemRole::Legal)->create();
        $member = User::factory()->withRole(SystemRole::Legal)->create(['manager_id' => $manager->id]);
        $memberOfMember = User::factory()->withRole(SystemRole::Legal)->create(['manager_id' => $member->id]);

        foreach ([$manager, $memberOfMember] as $newManager) {
            $this->patchJson(self::URL.'/'.$manager->id, ['manager_id' => $newManager->id])
                ->assertUnprocessable()->assertJsonValidationErrors('manager_id');
        }

        $this->patchJson(self::URL.'/'.$memberOfMember->id, ['manager_id' => $manager->id])->assertOk();
    }

    public function test_a_representative_who_becomes_a_web_user_loses_their_phone(): void
    {
        $rep = User::factory()->rep()->withRole(SystemRole::Rep)->create();
        $device = Device::factory()->for($rep)->create();
        $device->issueToken();

        $this->patchJson(self::URL.'/'.$rep->id, ['type' => 'WEB', 'email' => 'omar@example.com', 'role_id' => $this->roleId(SystemRole::Supervisor)])
            ->assertOk()->assertJsonPath('data.device', null);

        $this->assertTrue($device->refresh()->isRevoked());
        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    public function test_the_pickers_show_each_viewer_their_own_people(): void
    {
        $aleppo = Governorate::factory()->create();
        $rep = User::factory()->rep()->withRole(SystemRole::Rep)->hasAttached($aleppo)->create(['name' => 'Rep']);
        $worker = User::factory()->withRole(SystemRole::WarehouseWorker)->create(['name' => 'Worker']);
        $lawyer = User::factory()->withRole(SystemRole::Legal)->create(['name' => 'Lawyer', 'department' => Department::Legal]);
        User::factory()->withRole(SystemRole::Legal)->deactivated()->create(['department' => Department::Legal]);

        $ids = fn (string $query = ''): array => $this->getJson(self::URL.'/options'.$query)->assertOk()->json('data.*.id');

        $this->assertSame([$lawyer->id, $rep->id, $this->it->id, $worker->id], $ids());
        $this->assertCount(5, $ids('?include_inactive=true'));
        $this->assertSame([$worker->id], $ids('?role_key=warehouse_worker'));

        $this->actingAs(User::factory()->withRole(SystemRole::Supervisor)->hasAttached($aleppo)->create(), 'clerk');
        $this->assertSame([$rep->id], $ids());

        $this->signIn(SystemRole::Logistics);
        $this->assertSame([$worker->id], $ids('?purpose=assign_count'));

        $head = $this->signIn(SystemRole::Legal, ['department' => Department::Legal, 'is_department_head' => true]);
        $this->assertSame([$lawyer->id, $head->id], $ids('?purpose=department_member'));

        $this->actingAs($worker, 'clerk');
        $this->assertSame([], $ids());
    }

    public function test_the_purpose_picks_the_candidates(): void
    {
        $this->it->forceFill(['is_department_head' => true, 'department' => Department::It])->save();
        $agentUser = User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => Agent::factory()]);
        $rep = User::factory()->rep()->withRole(SystemRole::Rep)->create();

        $executive = $this->signIn(SystemRole::Executive);

        $this->getJson(self::URL.'/options?purpose=delegate')->assertJsonPath('data.*.id', [$this->it->id]);
        $this->getJson(self::URL.'/options?purpose=manager')->assertJsonPath('data.*.id', [$this->it->id, $executive->id]);
        $this->getJson(self::URL.'/options?purpose=rep_filter')->assertJsonPath('data.*.id', [$rep->id]);
        $this->assertContains($agentUser->id, $this->getJson(self::URL.'/options?purpose=flag_subject')->json('data.*.id'));
        $this->getJson(self::URL.'/options?purpose=department_member')->assertJsonPath('data', []);
    }
}
