<?php

namespace Tests\Feature\Models;

use App\Enums\ErrorCode;
use App\Enums\SystemRole;
use App\Exceptions\ApiException;
use App\Models\Delegation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_email_drops_the_clerk_account_matched_to_the_old_one(): void
    {
        $user = User::factory()->create(['clerk_user_id' => 'user_1']);

        $user->update(['name' => 'Amal']);
        $this->assertSame('user_1', $user->refresh()->clerk_user_id);

        $user->update(['email' => 'new@example.com']);
        $this->assertNull($user->refresh()->clerk_user_id);
    }

    public function test_only_a_role_with_the_permission_itself_may_decide_on_its_own_request(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $executive = User::factory()->withRole(SystemRole::Executive)->create();
        $delegate = User::factory()->withRole(SystemRole::Logistics)->create();

        $executive->ensureMayDecide('stock_counts.approve', $executive->id);
        $delegate->ensureMayDecide('stock_counts.approve', $executive->id, null);

        $this->expectExceptionObject(new ApiException(ErrorCode::SelfDecisionForbidden));

        $delegate->ensureMayDecide('stock_counts.approve', $executive->id, $delegate->id);
    }

    public function test_a_delegate_uses_the_permission_but_not_on_their_own_request(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $executive = User::factory()->withRole(SystemRole::Executive)->create();
        $delegate = User::factory()->withRole(SystemRole::Logistics)->create();
        Delegation::factory()->create(['delegator_id' => $executive->id, 'delegate_id' => $delegate->id]);

        $this->assertTrue($delegate->checkPermissionTo('stock_counts.approve'));
        $delegate->ensureMayDecide('stock_counts.approve', $executive->id);

        $this->expectExceptionObject(new ApiException(ErrorCode::SelfDecisionForbidden));

        $delegate->ensureMayDecide('stock_counts.approve', $delegate->id);
    }
}
