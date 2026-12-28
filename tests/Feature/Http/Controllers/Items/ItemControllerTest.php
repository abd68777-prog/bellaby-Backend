<?php

namespace Tests\Feature\Http\Controllers\Items;

use App\Enums\AuditAction;
use App\Enums\ItemType;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\UnitCost;
use App\Models\Upload;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ItemControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/items';

    private User $executive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->actingAs($this->executive, 'clerk');
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function input(array $fields = []): array
    {
        return ['name' => 'حليب', 'sku' => 'BL-1', 'type' => 'PRODUCT', ...$fields];
    }

    private function image(): Upload
    {
        return Upload::factory()->create(['user_id' => $this->executive->id, 'purpose' => UploadPurpose::ItemImage, 'disk' => 'public']);
    }

    public function test_only_items_manage_changes_items_with_a_401_or_a_403(): void
    {
        $item = Item::factory()->create();
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');

        $this->postJson(self::URL, $this->input())->assertForbidden();
        $this->patchJson(self::URL."/{$item->id}", $this->input())->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL."/{$item->id}")->assertUnauthorized();
        $this->postJson(self::URL, $this->input())->assertUnauthorized();
        $this->patchJson(self::URL."/{$item->id}", $this->input())->assertUnauthorized();
    }

    public function test_a_product_is_added_with_its_first_price_and_logged(): void
    {
        $this->postJson(self::URL, $this->input(['portfolio' => 'CORE', 'min_stock' => 5, 'initial_price' => ['amount' => '12.50']]))
            ->assertCreated()
            ->assertJsonPath('data.current_price', '12.50')
            ->assertJsonPath('data.current_unit_cost', null)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.site', null);

        $this->assertSame('2027-03-10', ItemPrice::query()->sole()->starts_on);
        $this->assertSame(0, UnitCost::query()->count());
        $this->assertSame([AuditAction::ItemCreate, AuditAction::ItemPriceCreate], AuditLog::query()->orderBy('id')->get()->pluck('action')->all());
    }

    public function test_the_first_amount_of_a_sample_is_its_unit_cost(): void
    {
        $this->postJson(self::URL, $this->input(['type' => 'SAMPLE', 'initial_price' => ['amount' => '1.00']]))
            ->assertCreated()
            ->assertJsonPath('data.current_unit_cost', '1.00')
            ->assertJsonPath('data.current_price', null);

        $this->assertSame(0, ItemPrice::query()->count());
        $this->assertSame(1, UnitCost::query()->count());
    }

    public function test_a_product_on_the_site_has_a_slug_a_description_and_an_image(): void
    {
        $image = $this->image();

        $this->postJson(self::URL, $this->input(['show_on_site' => true]))->assertUnprocessable()
            ->assertJsonValidationErrors(['site.slug', 'site.description', 'site.image_upload_id']);

        $id = $this->postJson(self::URL, $this->input(['show_on_site' => true, 'site' => ['slug' => 'milk-1', 'description' => 'x', 'image_upload_id' => $image->id]]))
            ->assertCreated()
            ->assertJsonPath('data.site.slug', 'milk-1')
            ->assertJsonPath('data.site.ingredients', '')
            ->json('data.id');

        // A field of `site` that is left out keeps its value.
        $this->patchJson(self::URL."/{$id}", $this->input(['site' => ['age_range' => '0-6']]))->assertOk()
            ->assertJsonPath('data.site.description', 'x')
            ->assertJsonPath('data.site.age_range', '0-6');
        $this->assertSame($image->id, Item::query()->sole()->image_upload_id);

        $this->patchJson(self::URL."/{$id}", $this->input(['site' => ['image_upload_id' => null]]))->assertUnprocessable()
            ->assertJsonValidationErrors('site.image_upload_id');
    }

    public function test_wrong_input_receives_a_422(): void
    {
        Item::factory()->create(['sku' => 'BL-1']);
        $other = Upload::factory()->create(['purpose' => UploadPurpose::ItemImage]);

        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['name', 'sku', 'type']);
        $this->postJson(self::URL, $this->input(['site' => ['image_upload_id' => $other->id], 'initial_price' => ['amount' => '1.5']]))
            ->assertUnprocessable()->assertJsonValidationErrors(['sku', 'site.image_upload_id', 'initial_price.amount']);
        $this->postJson(self::URL, $this->input(['sku' => 'S-1', 'type' => 'SAMPLE', 'portfolio' => 'CORE', 'show_on_site' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors(['portfolio', 'show_on_site']);
    }

    public function test_the_type_of_an_item_never_changes(): void
    {
        $item = Item::factory()->create(['sku' => 'BL-1']);

        $this->patchJson(self::URL."/{$item->id}", $this->input(['type' => 'SAMPLE']))->assertUnprocessable()->assertJsonValidationErrors('type');

        $this->assertSame(ItemType::Product, $item->refresh()->type);
    }

    public function test_a_change_is_logged_and_no_change_is_not(): void
    {
        $item = Item::factory()->create(['name' => 'a', 'sku' => 'BL-1']);

        $this->patchJson(self::URL."/{$item->id}", $this->input(['name' => 'b', 'initial_price' => ['amount' => '9.00']]))->assertOk()
            ->assertJsonPath('data.name', 'b');
        $this->patchJson(self::URL."/{$item->id}", $this->input(['name' => 'b']))->assertOk();

        $log = AuditLog::query()->sole();
        $this->assertSame(['name' => 'a'], $log->before);
        $this->assertSame(['name' => 'b'], $log->after);
        // The first price is set with the item only.
        $this->assertSame(0, ItemPrice::query()->count());
    }

    public function test_the_reason_stays_with_an_inactive_item_and_the_time_does_not_move(): void
    {
        $item = Item::factory()->create(['sku' => 'BL-1']);
        $url = self::URL."/{$item->id}";

        $this->patchJson($url, $this->input(['is_active' => false, 'deactivation_reason' => 'توقف']))->assertOk()
            ->assertJsonPath('data.deactivation_reason', 'توقف');
        $deactivatedAt = $item->refresh()->deactivated_at;
        $this->travel(1)->days();

        // Without `is_active = false` a reason is ignored, and none sent keeps it.
        $this->patchJson($url, $this->input(['deactivation_reason' => 'x']))->assertOk()
            ->assertJsonPath('data.deactivation_reason', 'توقف');
        $this->patchJson($url, $this->input(['is_active' => false]))->assertOk()
            ->assertJsonPath('data.deactivation_reason', 'توقف');
        $this->patchJson($url, $this->input(['is_active' => false, 'deactivation_reason' => 'غيره']))->assertOk()
            ->assertJsonPath('data.deactivation_reason', 'غيره');
        $this->assertEquals($deactivatedAt, $item->refresh()->deactivated_at);

        $this->patchJson($url, $this->input(['is_active' => true]))->assertOk()
            ->assertJsonPath('data.deactivation_reason', null)
            ->assertJsonPath('data.deactivated_at', null);
    }

    public function test_the_amounts_are_shown_only_to_who_may_see_them(): void
    {
        ItemPrice::factory()->create();
        UnitCost::factory()->create();
        $url = self::URL.'?sort=created_at';

        $this->getJson($url)->assertOk()->assertJsonPath('data.0.current_price', '10.00')->assertJsonPath('data.1.current_unit_cost', '10.00');

        $this->actingAs(User::factory()->withRole(SystemRole::Agent)->create(), 'clerk');
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.current_price', '10.00')->assertJsonPath('data.1.current_unit_cost', null);

        // Or the clerk guard would still answer with the agent.
        Auth::forgetGuards();
        $this->actingAs(User::factory()->rep()->withRole(SystemRole::Rep)->create(), 'rep');
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.current_price', null)->assertJsonPath('data.1.current_unit_cost', null);
    }

    public function test_the_current_price_is_the_latest_that_has_started(): void
    {
        $item = Item::factory()->create();

        foreach (['2027-01-01' => '1.00', '2027-03-10' => '2.00', '2027-03-11' => '3.00'] as $startsOn => $amount) {
            ItemPrice::factory()->create(['item_id' => $item->id, 'starts_on' => $startsOn, 'amount' => $amount]);
        }

        $this->getJson(self::URL."/{$item->id}")->assertOk()->assertJsonPath('data.current_price', '2.00');
    }

    public function test_the_list_filters_and_searches(): void
    {
        Item::factory()->create(['name' => 'alpha', 'sku' => 'A-1', 'portfolio' => 'CORE']);
        Item::factory()->sample()->create(['name' => 'beta', 'sku' => 'B-1']);
        Item::factory()->create(['name' => 'gamma', 'sku' => 'C-1', 'type' => ItemType::Promo, 'is_active' => false]);
        $names = fn (string $query): array => $this->getJson(self::URL.'?'.$query)->assertOk()->json('data.*.name');

        $this->assertSame(['alpha', 'beta', 'gamma'], $names(''));
        $this->assertSame(['beta', 'gamma'], $names('type=SAMPLE&type=PROMO'));
        $this->assertSame(['gamma'], $names('is_active=false'));
        $this->assertSame(['alpha'], $names('portfolio=CORE'));
        $this->assertSame(['beta'], $names('q=B-1'));
        $this->assertSame(['gamma', 'beta', 'alpha'], $names('sort=-name'));
        $this->assertSame([], $names('show_on_site=true'));
    }

    public function test_the_list_takes_the_same_queries_however_many_there_are(): void
    {
        ItemPrice::factory()->count(3)->create();
        $this->getJson(self::URL);

        // Count, items, prices and unit costs; these items have no image.
        $this->expectsDatabaseQueryCount(4);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_an_unknown_item_receives_a_404(): void
    {
        $this->getJson(self::URL.'/999999')->assertNotFound();
        $this->patchJson(self::URL.'/999999', $this->input())->assertNotFound();
    }
}
