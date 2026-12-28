<?php

namespace Tests\Feature\Http\Controllers\Geo;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Country;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class RegionControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/geo/regions';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
    }

    /**
     * @return array<string, mixed>
     */
    private function input(string $name = 'الشمالية'): array
    {
        return ['country_id' => Country::query()->value('id'), 'name' => $name, 'class' => 'A'];
    }

    public function test_only_geo_manage_changes_the_regions_with_a_401_or_a_403(): void
    {
        $region = Region::factory()->create();
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');

        $this->postJson(self::URL, $this->input())->assertForbidden();
        $this->patchJson(self::URL."/{$region->id}", ['name' => 'x'])->assertForbidden();

        Auth::forgetGuards();
        $this->postJson(self::URL, $this->input())->assertUnauthorized();
        $this->patchJson(self::URL."/{$region->id}", ['name' => 'x'])->assertUnauthorized();
    }

    public function test_a_region_is_added_with_a_201_and_logged(): void
    {
        $this->postJson(self::URL, $this->input())->assertCreated()
            ->assertJsonPath('data.countries.0.regions.0.name', 'الشمالية')
            ->assertJsonPath('data.countries.0.regions.0.governorates', []);

        $log = AuditLog::query()->sole();
        $this->assertSame(AuditAction::RegionCreate, $log->action);
        $this->assertSame('A', $log->after['class'] ?? null);
    }

    public function test_a_region_is_changed_and_the_log_keeps_what_changed(): void
    {
        $region = Region::factory()->create(['name' => 'a']);

        $this->patchJson(self::URL."/{$region->id}", ['name' => 'a', 'class' => 'C'])->assertOk()
            ->assertJsonPath('data.countries.0.regions.0.class', 'C');
        // The same again changes nothing.
        $this->patchJson(self::URL."/{$region->id}", ['class' => 'C'])->assertOk();

        $log = AuditLog::query()->sole();
        $this->assertSame(['class' => 'A'], $log->before);
        $this->assertSame(['class' => 'C'], $log->after);
    }

    public function test_wrong_input_receives_a_422_and_an_unknown_region_a_404(): void
    {
        $region = Region::factory()->create(['name' => 'a']);
        Region::factory()->create(['name' => 'b']);

        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['country_id', 'name', 'class']);
        $this->postJson(self::URL, $this->input('a'))->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson(self::URL, ['country_id' => 999, 'name' => 'c', 'class' => 'Z'])->assertUnprocessable()->assertJsonValidationErrors(['country_id', 'class']);
        $this->patchJson(self::URL."/{$region->id}", ['name' => 'b'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson(self::URL.'/999999', ['name' => 'x'])->assertNotFound();
    }
}
