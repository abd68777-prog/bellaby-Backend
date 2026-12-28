<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_account_is_an_it_one_and_is_logged(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->artisan('app:create-user', ['email' => 'First.User@Example.com'])->assertSuccessful();

        $user = User::query()->sole();
        $this->assertSame(['first.user@example.com', 'first.user', UserType::Web], [$user->email, $user->name, $user->type]);
        $this->assertTrue($user->hasRole(SystemRole::It));
        $this->assertSame(AuditAction::UserCreate, AuditLog::query()->sole()->action);
    }

    public function test_another_web_role_and_a_name_can_be_given(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->artisan('app:create-user', ['email' => 'a@example.com', '--name' => 'ليلى', '--role' => 'logistics'])->assertSuccessful();

        $this->assertTrue(User::query()->where('name', 'ليلى')->sole()->hasRole(SystemRole::Logistics));
    }

    public function test_a_bad_email_role_or_a_taken_email_fails(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        User::factory()->create(['email' => 'taken@example.com']);

        $this->artisan('app:create-user', ['email' => 'nobody'])->assertFailed();
        $this->artisan('app:create-user', ['email' => 'a@example.com', '--role' => 'rep'])->assertFailed();
        $this->artisan('app:create-user', ['email' => 'a@example.com', '--role' => 'agent'])->assertFailed();
        $this->artisan('app:create-user', ['email' => 'taken@example.com'])->assertFailed();

        $this->assertSame(1, User::query()->count());
    }

    public function test_it_says_so_when_the_roles_are_missing(): void
    {
        $this->artisan('app:create-user', ['email' => 'a@example.com'])
            ->expectsOutputToContain('RolesAndPermissionsSeeder')
            ->assertFailed();
    }
}
