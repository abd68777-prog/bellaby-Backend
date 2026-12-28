<?php

namespace Tests\Feature\Http\Controllers\Geo;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Governorate;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GovernorateControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/geo/governorates';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
    }

    private function add(Region $region, string $name = 'حلب'): Governorate
    {
        $this->postJson(self::URL, ['region_id' => $region->id, 'name' => $name])->assertCreated();

        return Governorate::query()->where('name', $name)->sole();
    }

    /**
     * @return array<string, int> Month => region.
     */
    private function history(Governorate $governorate): array
    {
        return DB::table('governorate_regions')->where('governorate_id', $governorate->id)->orderBy('effective_month')->pluck('region_id', 'effective_month')->all();
    }

    public function test_only_geo_manage_changes_the_governorates_with_a_401_or_a_403(): void
    {
        $governorate = Governorate::factory()->create();
        $input = ['region_id' => $governorate->region_id, 'name' => 'x'];
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');

        $this->postJson(self::URL, $input)->assertForbidden();
        $this->patchJson(self::URL."/{$governorate->id}", $input)->assertForbidden();

        Auth::forgetGuards();
        $this->postJson(self::URL, $input)->assertUnauthorized();
        $this->patchJson(self::URL."/{$governorate->id}", $input)->assertUnauthorized();
    }

    public function test_a_governorate_counts_in_its_region_from_the_month_it_is_added(): void
    {
        $this->travelTo('2027-03-10 12:00:00');
        $region = Region::factory()->create();

        $governorate = $this->add($region);

        $this->assertSame(['2027-03' => $region->id], $this->history($governorate));
        $this->assertSame(AuditAction::GovernorateCreate, AuditLog::query()->sole()->action);
    }

    public function test_a_move_shows_at_once_and_counts_from_the_next_month(): void
    {
        // Already April in Damascus, so the move counts from May.
        [$old, $new] = Region::factory()->count(2)->create()->all();
        $this->travelTo('2027-03-10 12:00:00');
        $governorate = $this->add($old);
        $this->travelTo('2027-03-31 22:00:00');

        $this->patchJson(self::URL."/{$governorate->id}", ['region_id' => $new->id])->assertOk()
            ->assertJsonPath('data.countries.0.regions.0.governorates', [])
            ->assertJsonPath('data.countries.0.regions.1.governorates.0.name', 'حلب');

        $this->assertSame(['2027-03' => $old->id, '2027-05' => $new->id], $this->history($governorate));
        $log = AuditLog::query()->where('action', AuditAction::GovernorateUpdate)->sole();
        $this->assertSame(['region_id' => $old->id], $log->before);
        $this->assertSame(['region_id' => $new->id], $log->after);
    }

    public function test_a_move_taken_back_in_the_same_month_leaves_the_next_month_as_it_was(): void
    {
        $this->travelTo('2027-03-10 12:00:00');
        [$old, $new] = Region::factory()->count(2)->create()->all();
        $governorate = $this->add($old);

        $this->patchJson(self::URL."/{$governorate->id}", ['region_id' => $new->id])->assertOk();
        $this->patchJson(self::URL."/{$governorate->id}", ['region_id' => $old->id])->assertOk();

        $this->assertSame(['2027-03' => $old->id, '2027-04' => $old->id], $this->history($governorate));
    }

    public function test_a_rename_leaves_the_history_and_no_change_is_not_logged(): void
    {
        $governorate = $this->add(Region::factory()->create());

        $this->patchJson(self::URL."/{$governorate->id}", ['name' => 'إدلب'])->assertOk();
        $this->patchJson(self::URL."/{$governorate->id}", ['name' => 'إدلب', 'region_id' => $governorate->region_id])->assertOk();

        $this->assertCount(1, $this->history($governorate));
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::GovernorateUpdate)->count());
    }

    public function test_wrong_input_receives_a_422_and_an_unknown_governorate_a_404(): void
    {
        $governorate = Governorate::factory()->create(['name' => 'a']);
        Governorate::factory()->create(['name' => 'b']);

        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['region_id', 'name']);
        $this->postJson(self::URL, ['region_id' => 999999, 'name' => 'a'])->assertUnprocessable()->assertJsonValidationErrors(['region_id', 'name']);
        $this->patchJson(self::URL."/{$governorate->id}", ['name' => 'b'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson(self::URL.'/999999', ['name' => 'x'])->assertNotFound();
    }
}
