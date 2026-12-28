<?php

namespace Tests\Feature\Http\Controllers\Stock;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class LocationControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/locations';

    public function test_a_guest_receives_a_401_and_only_locations_manage_adds_one(): void
    {
        $this->signIn(User::factory()->withRole(SystemRole::It)->create());
        $this->postJson(self::URL, ['name' => 'x'])->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL, ['name' => 'x'])->assertUnauthorized();
    }

    public function test_the_places_are_listed_with_their_holders(): void
    {
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.name', ['المستودع الرئيسي', 'وكالة النور', 'سامر'])
            ->assertJsonPath('data.0.user', null)
            ->assertJsonPath('data.1.agent.name', 'وكالة النور')
            ->assertJsonPath('data.1.user.id', $this->agentUser->id)
            ->assertJsonPath('data.2.user.id', $this->rep->id);

        $this->getJson(self::URL.'?type=REP')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::URL.'?q='.urlencode('النور'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::URL.'?is_active=false')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_each_role_sees_its_places(): void
    {
        $names = function (User $user): array {
            $this->signIn($user);

            return $this->getJson(self::URL)->assertOk()->json('data.*.name');
        };

        $this->assertSame(['وكالة النور'], $names($this->agentUser));
        $this->assertSame(['المستودع الرئيسي'], $names(User::factory()->withRole(SystemRole::WarehouseWorker)->create()));
        $this->assertSame(['المستودع الرئيسي'], $names(User::factory()->withRole(SystemRole::Supervisor)->create()));
        $this->assertSame([], $names(User::factory()->withRole(SystemRole::Agent)->create()));
    }

    public function test_a_warehouse_is_added_with_a_201_and_logged(): void
    {
        $this->postJson(self::URL, ['name' => 'حلب'])->assertCreated()
            ->assertJsonPath('data.type', 'WAREHOUSE')
            ->assertJsonPath('data.user', null)
            ->assertJsonPath('data.is_active', true);

        $this->assertSame(AuditAction::LocationCreate, AuditLog::query()->sole()->action);
    }

    public function test_a_name_in_use_or_none_receives_a_422(): void
    {
        $this->postJson(self::URL, ['name' => 'المستودع الرئيسي'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors('name');
    }
}
