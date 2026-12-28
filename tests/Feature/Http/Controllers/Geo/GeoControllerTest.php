<?php

namespace Tests\Feature\Http\Controllers\Geo;

use App\Enums\RegionClass;
use App\Enums\SystemRole;
use App\Models\Governorate;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeoControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/geo';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_a_guest_receives_a_401(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_the_country_is_there_from_the_start(): void
    {
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.countries.0.name', 'سوريا')
            ->assertJsonPath('data.countries.0.regions', []);
    }

    public function test_a_rep_receives_the_whole_tree_in_three_queries(): void
    {
        $region = Region::factory()->create(['name' => 'الشمالية', 'class' => RegionClass::B]);
        Governorate::factory()->create(['region_id' => $region->id, 'name' => 'حلب']);
        Governorate::factory()->create(['name' => 'درعا']);
        $this->actingAs(User::factory()->rep()->withRole(SystemRole::Rep)->create(), 'rep');
        $this->getJson(self::URL);

        $this->expectsDatabaseQueryCount(3);
        $this->getJson(self::URL)->assertOk()
            ->assertJsonCount(2, 'data.countries.0.regions')
            ->assertJsonPath('data.countries.0.regions.0.class', 'B')
            ->assertJsonPath('data.countries.0.regions.0.governorates.*.name', ['حلب']);
    }
}
