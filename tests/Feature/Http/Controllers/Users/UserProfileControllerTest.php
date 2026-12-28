<?php

namespace Tests\Feature\Http\Controllers\Users;

use App\Enums\AuditAction;
use App\Enums\ConfidentialEntity;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Models\AuditLog;
use App\Models\EmploymentContract;
use App\Models\Upload;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->employee = User::factory()->withRole(SystemRole::Logistics)->create();
    }

    private function signIn(SystemRole $role): User
    {
        $user = User::factory()->withRole($role)->create();
        $this->actingAs($user, 'clerk');

        return $user;
    }

    private function url(string $page): string
    {
        return "/api/v1/users/{$this->employee->id}/{$page}";
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $this->getJson($this->url('profile'))->assertUnauthorized();
        $this->putJson($this->url('contract'), [])->assertUnauthorized();

        $this->signIn(SystemRole::Monitoring);
        $this->getJson($this->url('profile'))->assertForbidden();
        $this->signIn(SystemRole::It);
        $this->putJson($this->url('contract'), ['salary' => '1.00'])->assertForbidden();
    }

    public function test_an_unknown_user_receives_a_404(): void
    {
        $this->signIn(SystemRole::Executive);

        $this->getJson('/api/v1/users/999999/profile')->assertNotFound();
        $this->putJson('/api/v1/users/999999/contract', ['salary' => '1.00'])->assertNotFound();
    }

    public function test_a_contract_is_shown_to_accounting_and_the_view_is_logged(): void
    {
        EmploymentContract::factory()->for($this->employee)->create();
        $accountant = $this->signIn(SystemRole::Accounting);

        $this->getJson($this->url('profile'))->assertOk()
            ->assertJsonPath('data.user.id', $this->employee->id)
            ->assertJsonPath('data.contract', ['file' => null, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'salary' => '850.00']);

        $this->assertDatabaseHas('access_logs', [
            'user_id' => $accountant->id,
            'entity_type' => ConfidentialEntity::Contract,
            'entity_id' => $this->employee->id,
            'entity_title' => $this->employee->name,
        ]);
    }

    public function test_it_opens_the_profile_without_the_contract(): void
    {
        EmploymentContract::factory()->for($this->employee)->create();
        $this->signIn(SystemRole::It);

        $this->getJson($this->url('profile'))->assertOk()->assertJsonPath('data.contract', null);

        $this->assertDatabaseEmpty('access_logs');
    }

    public function test_the_employee_does_not_see_their_contract(): void
    {
        EmploymentContract::factory()->for($this->employee)->create();

        $this->actingAs($this->employee, 'clerk')->getJson('/api/v1/me/profile')->assertOk()->assertJsonPath('data.contract', null);
    }

    public function test_a_contract_is_saved_and_its_values_stay_out_of_the_audit_log(): void
    {
        Storage::fake('local');
        $executive = $this->signIn(SystemRole::Executive);
        $file = Upload::factory()->for($executive)->create(['purpose' => UploadPurpose::Contract, 'mime' => 'application/pdf']);

        $this->putJson($this->url('contract'), ['file_upload_id' => $file->id, 'starts_on' => '2026-01-01', 'ends_on' => null, 'salary' => '1250.00'])->assertOk()
            ->assertJsonPath('data.contract.file.upload_id', $file->id)
            ->assertJsonPath('data.contract.ends_on', null)
            ->assertJsonPath('data.contract.salary', '1250.00');

        $log = AuditLog::query()->sole();
        $this->assertSame([AuditAction::UserUpdateContract, $this->employee->id], [$log->action, $log->entity_id]);
        $this->assertNull($log->before);
        $this->assertSame(['changed_fields'], array_keys($log->after ?? []));
        $this->assertStringNotContainsString('1250', (string) json_encode($log->after));
    }

    public function test_an_update_keeps_the_fields_that_were_not_sent(): void
    {
        EmploymentContract::factory()->for($this->employee)->create();
        $this->signIn(SystemRole::Accounting);

        $this->putJson($this->url('contract'), ['salary' => '900.00'])->assertOk()
            ->assertJsonPath('data.contract.starts_on', '2026-01-01')
            ->assertJsonPath('data.contract.salary', '900.00');
        $this->assertSame(['changed_fields' => ['salary']], AuditLog::query()->sole()->after);

        $this->putJson($this->url('contract'), ['salary' => '900.00'])->assertOk();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongInputs(): array
    {
        return [
            'end before start' => [['starts_on' => '2026-05-01', 'ends_on' => '2026-04-30'], 'ends_on'],
            'end before the stored start' => [['ends_on' => '2025-12-31'], 'ends_on'],
            'numeric salary' => [['salary' => 1250], 'salary'],
            'negative salary' => [['salary' => '-1.00'], 'salary'],
            'one decimal' => [['salary' => '1250.5'], 'salary'],
            'wrong date' => [['starts_on' => '01/05/2026'], 'starts_on'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('wrongInputs')]
    public function test_a_wrong_input_receives_a_422(array $input, string $field): void
    {
        EmploymentContract::factory()->for($this->employee)->create();
        $this->signIn(SystemRole::Executive);

        $this->putJson($this->url('contract'), $input)->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseHas('employment_contracts', ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'salary' => '850.00']);
    }

    public function test_a_file_of_another_purpose_or_uploader_receives_a_422(): void
    {
        $executive = $this->signIn(SystemRole::Executive);
        $uploads = [Upload::factory()->for($executive)->create(), Upload::factory()->create(['purpose' => UploadPurpose::Contract])];

        foreach ($uploads as $upload) {
            $this->putJson($this->url('contract'), ['file_upload_id' => $upload->id])->assertUnprocessable()->assertJsonValidationErrors('file_upload_id');
        }
    }
}
