<?php

namespace Tests\Feature\Http\Controllers\PublicWebsite;

use App\Enums\SettingGroup;
use App\Enums\SitePageSlug;
use App\Enums\UploadPurpose;
use App\Models\Agent;
use App\Models\Governorate;
use App\Models\Item;
use App\Models\Setting;
use App\Models\SitePage;
use App\Models\Upload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicContentTest extends TestCase
{
    use RefreshDatabase;

    // The site

    public function test_anyone_reads_the_companys_name_and_the_notice(): void
    {
        $this->getJson('/api/v1/public/site')->assertOk()->assertExactJson(['data' => ['breastfeeding_notice' => '', 'company_name' => 'Bellaby']]);

        Setting::query()->create(['group' => SettingGroup::Site, 'values' => ['breastfeeding_notice' => 'حليب الأم هو الأفضل']]);

        $this->getJson('/api/v1/public/site')->assertOk()->assertJsonPath('data.breastfeeding_notice', 'حليب الأم هو الأفضل');
    }

    // The pages

    public function test_a_page_shows_its_products_in_its_order_without_those_that_left(): void
    {
        $image = $this->image(UploadPurpose::SiteImage);
        $page = SitePage::of(SitePageSlug::Home);
        $page->update(['title' => 'أهلًا', 'sections' => [
            ['id' => 'a', 'type' => 'hero', 'title' => 'بيلابي', 'body' => null, 'image_upload_id' => $image->id, 'button' => null, 'items' => []],
        ]]);
        $page->featuredItems()->attach([
            $this->product(['site_slug' => 'second'])->id => ['position' => 1],
            $this->product(['site_slug' => 'first'])->id => ['position' => 0],
            $this->product(['show_on_site' => false])->id => ['position' => 2],
            $this->product(['is_active' => false])->id => ['position' => 3],
        ]);

        $response = $this->getJson('/api/v1/public/pages/home')->assertOk()
            ->assertJsonPath('data.title', 'أهلًا')
            ->assertJsonPath('data.sections.0.image.upload_id', $image->id)
            ->assertJsonMissingPath('data.featured_item_ids');

        $this->assertSame(['first', 'second'], $response->json('data.featured_products.*.slug'));
    }

    public function test_there_are_two_pages_and_no_other(): void
    {
        $this->getJson('/api/v1/public/pages/about')->assertOk()->assertJsonPath('data.title', 'من نحن');
        $this->getJson('/api/v1/public/pages/contact')->assertNotFound();
    }

    // The products

    public function test_the_products_are_those_on_the_website_by_name(): void
    {
        $image = $this->image(UploadPurpose::ItemImage);
        $this->product(['name' => 'B', 'site_slug' => 'b']);
        $this->product(['name' => 'A', 'site_slug' => 'a', 'site_description' => 'وصف', 'site_ingredients' => 'حليب', 'site_age_range' => '0–6 أشهر', 'image_upload_id' => $image->id]);

        foreach (self::hiddenItems() as [$attributes]) {
            $this->product($attributes);
        }

        $response = $this->getJson('/api/v1/public/products')->assertOk();

        $this->assertSame(['a', 'b'], $response->json('data.*.slug'));
        $product = ['slug' => 'a', 'name' => 'A', 'description' => 'وصف', 'ingredients' => 'حليب', 'age_range' => '0–6 أشهر', 'image_url' => $image->url()];
        $this->assertSame($product, $response->json('data.0'));
        $this->getJson('/api/v1/public/products/a')->assertOk()->assertExactJson(['data' => $product]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('hiddenItems')]
    public function test_what_is_not_on_the_website_is_not_found(array $attributes): void
    {
        $this->product([...$attributes, 'site_slug' => 'hidden']);

        $this->getJson('/api/v1/public/products/hidden')->assertNotFound();
        $this->getJson('/api/v1/public/products/unknown')->assertNotFound();
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function hiddenItems(): array
    {
        return ['not shown' => [['show_on_site' => false]], 'inactive' => [['is_active' => false]], 'a sample' => [['type' => 'SAMPLE']]];
    }

    // Where to buy

    public function test_the_agencies_on_the_website_are_listed_by_governorate(): void
    {
        [$aleppo, $damascus, $empty] = [$this->governorate('حلب'), $this->governorate('دمشق'), $this->governorate('إدلب')];
        $this->agent(['name' => 'B', 'site_phone' => '0944000000'], $damascus, $aleppo);
        $this->agent(['name' => 'A', 'phone' => '0999999999'], $damascus);
        $this->agent(['show_on_site' => false], $damascus, $empty);
        $this->agent(['is_active' => false], $damascus, $empty);

        $response = $this->getJson('/api/v1/public/where-to-buy')->assertOk()->assertExactJson(['data' => [
            ['governorate' => ['id' => $aleppo->id, 'name' => 'حلب'], 'agents' => [['name' => 'B', 'phone' => '0944000000']]],
            ['governorate' => ['id' => $damascus->id, 'name' => 'دمشق'], 'agents' => [['name' => 'A', 'phone' => null], ['name' => 'B', 'phone' => '0944000000']]],
        ]]);

        $this->assertStringNotContainsString('0999999999', (string) $response->getContent());
    }

    public function test_the_agencies_are_filtered_by_governorate(): void
    {
        [$aleppo, $damascus] = [$this->governorate('حلب'), $this->governorate('دمشق')];
        $this->agent([], $aleppo, $damascus);

        $this->getJson("/api/v1/public/where-to-buy?governorate_id={$damascus->id}")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.governorate.id', $damascus->id);
        $this->getJson('/api/v1/public/where-to-buy?governorate_id=0')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/public/where-to-buy?governorate_id=aleppo')->assertUnprocessable()->assertJsonValidationErrors(['governorate_id']);
    }

    // Queries

    #[DataProvider('lists')]
    public function test_a_list_takes_the_same_queries_however_long_it_is(string $url): void
    {
        $add = function (): void {
            $product = $this->product(['image_upload_id' => $this->image(UploadPurpose::ItemImage)->id]);
            SitePage::of(SitePageSlug::Home)->featuredItems()->attach($product->id, ['position' => 0]);
            $this->agent([], $this->governorate(fake()->unique()->city()));
        };
        $queries = function () use ($url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson($url)->assertOk();

            return count(DB::getQueryLog());
        };

        $add();
        $few = $queries();
        $add();
        $add();

        $this->assertSame($few, $queries());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function lists(): array
    {
        return ['products' => ['/api/v1/public/products'], 'page' => ['/api/v1/public/pages/home'], 'agencies' => ['/api/v1/public/where-to-buy']];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(array $attributes = []): Item
    {
        return Item::factory()->create(['show_on_site' => true, 'site_slug' => fake()->unique()->slug(), 'site_description' => 'وصف', ...$attributes]);
    }

    private function image(UploadPurpose $purpose): Upload
    {
        return Upload::factory()->create(['purpose' => $purpose, 'disk' => 'public']);
    }

    private function governorate(string $name): Governorate
    {
        return Governorate::factory()->create(['name' => $name]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function agent(array $attributes, Governorate ...$governorates): Agent
    {
        $agent = Agent::factory()->create(['show_on_site' => true, ...$attributes]);
        $agent->governorates()->attach(array_column($governorates, 'id'));

        return $agent;
    }
}
