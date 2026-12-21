<?php

namespace Tests\Feature\Models;

use App\Models\User;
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
}
