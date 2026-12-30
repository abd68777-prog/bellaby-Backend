<?php

namespace Tests\Feature\Http\Controllers\Lists;

use App\Enums\ListKey;
use App\Enums\SystemRole;
use App\Models\Governorate;
use App\Models\ListEntry;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class LookupControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/lookups';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_a_guest_receives_a_401(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_the_app_receives_every_list_with_the_active_values_in_order(): void
    {
        ListEntry::factory()->create(['name' => 'b', 'position' => 2]);
        ListEntry::factory()->create(['name' => 'a', 'position' => 1]);
        ListEntry::factory()->create(['name' => 'off', 'position' => 3, 'is_active' => false]);
        $this->actingAs(User::factory()->rep()->withRole(SystemRole::Rep)->create(), 'rep');

        $data = $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.specialties.*.name', ['a', 'b'])
            ->assertJsonPath('data.return_reasons.0.system_key', 'BATCH_RECALL')
            ->assertJsonPath('data.visit_purposes', [])
            ->assertJsonPath('data.expense_categories.*.name', ['عينات ومواد', 'المواصلات'])
            ->assertJsonPath('data.departments.0.value', 'EXECUTIVE')
            ->assertJsonPath('data.rating_scale.0', ['value' => 100, 'label' => 'ممتاز'])
            ->assertJsonPath('data.enum_labels.RegionClass.1', ['value' => 'B', 'label' => 'نمو'])
            ->assertJsonPath('data.market_intel_fields.COMPETITOR_PRICE.fields.2.type', 'integer')
            ->assertJsonPath('data.market_intel_fields.REQUESTED_PRODUCT.fields.2.options.0.value', 'RARE')
            ->assertJsonCount(10, 'data.list_keys')
            ->json('data');

        foreach (ListKey::cases() as $key) {
            $this->assertArrayHasKey($key->value, $data);
        }
    }

    public function test_the_lists_take_two_queries_together_and_the_places_three(): void
    {
        Governorate::factory()->create(['name' => 'حلب']);
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');
        $this->getJson(self::URL);

        $this->expectsDatabaseQueryCount(5);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.geo.countries.0.regions.0.governorates.0.name', 'حلب');
    }

    public function test_the_enum_labels_are_the_contracts(): void
    {
        $contract = Yaml::parseFile(base_path('docs/openapi.yml'));
        $expected = [];

        foreach ($contract['components']['schemas'] as $name => $schema) {
            if (isset($schema['x-enum-labels'])) {
                $expected[$name] = $schema['x-enum-labels'];
            }
        }

        ksort($expected);
        $this->assertSame($expected, config('enum_labels'));
    }

    public function test_the_list_names_are_the_contracts(): void
    {
        $this->assertSame(
            config('enum_labels.ListKey'),
            array_column(ListKey::options(), 'label', 'value'),
        );
    }
}
