<?php

namespace Tests\Feature\Http\Controllers\Settings;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SiteSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/settings/site';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
        $this->getJson(self::URL)->assertForbidden();
        $this->putJson(self::URL, ['company_name' => 'x'])->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->putJson(self::URL, ['company_name' => 'x'])->assertUnauthorized();
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_the_notice_is_saved_and_logged_and_the_rest_stays(): void
    {
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data', ['breastfeeding_notice' => '', 'company_name' => 'Bellaby']);

        $this->putJson(self::URL, ['breastfeeding_notice' => 'حليب الأم هو الأفضل'])->assertOk()
            ->assertJsonPath('data.breastfeeding_notice', 'حليب الأم هو الأفضل')
            ->assertJsonPath('data.company_name', 'Bellaby');

        $this->assertSame(AuditAction::SiteSettingUpdate, AuditLog::query()->sole()->action);
    }

    public function test_an_emptied_field_receives_a_422(): void
    {
        $this->putJson(self::URL, ['breastfeeding_notice' => ''])->assertUnprocessable()->assertJsonValidationErrors('breastfeeding_notice');
        $this->putJson(self::URL, ['company_name' => str_repeat('x', 151)])->assertUnprocessable();

        $this->assertDatabaseCount('settings', 0);
    }
}
