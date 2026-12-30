<?php

namespace Tests\Feature\Http\Controllers\Website;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\SitePage;
use App\Models\Upload;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SitePageControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/site/pages/home';

    private User $it;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->it = User::factory()->withRole(SystemRole::It)->create();
        $this->signIn($this->it);
    }

    public function test_the_pages_are_for_it_alone(): void
    {
        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->putJson(self::URL, $this->page())->assertUnauthorized();

        foreach ([SystemRole::SalesManager, SystemRole::Executive, SystemRole::Monitoring] as $role) {
            $this->signIn(User::factory()->withRole($role)->create());
            $this->getJson(self::URL)->assertForbidden();
            $this->putJson(self::URL, $this->page())->assertForbidden();
        }
    }

    public function test_there_are_two_pages_and_no_other(): void
    {
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.title', 'الرئيسية')
            ->assertJsonPath('data.sections', []);
        $this->getJson('/api/v1/site/pages/about')->assertOk()->assertJsonPath('data.title', 'من نحن');

        $this->getJson('/api/v1/site/pages/contact')->assertNotFound();
        $this->putJson('/api/v1/site/pages/contact', $this->page())->assertNotFound();
    }

    public function test_it_saves_the_whole_page(): void
    {
        [$hero, $gallery] = [$this->image(), $this->image()];
        [$first, $second] = [$this->product(), $this->product()];

        $response = $this->save([
            'slug' => 'about',
            'updated_at' => '2020-01-01T00:00:00Z',
            'title' => 'أهلًا',
            'sections' => [
                ['type' => 'stats', 'items' => [['label' => 'صيدلية', 'value' => '+500']], 'order' => 9],
                ['id' => 'top', 'type' => 'hero', 'title' => 'بيلابي', 'body' => 'نص', 'image' => ['upload_id' => $hero->id], 'button' => ['label' => 'منتجاتنا', 'href' => '/products'], 'order' => 2],
            ],
            'featured_item_ids' => [$second->id, $first->id],
            'images' => [['upload_id' => $gallery->id]],
            'seo_title' => 'بيلابي',
            'seo_description' => 'وصف',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.slug', 'home')
            ->assertJsonPath('data.title', 'أهلًا')
            ->assertJsonPath('data.sections.0.id', 'top')
            ->assertJsonPath('data.sections.0.order', 1)
            ->assertJsonPath('data.sections.0.image.upload_id', $hero->id)
            ->assertJsonPath('data.sections.0.button.href', '/products')
            ->assertJsonPath('data.sections.1.order', 2)
            ->assertJsonPath('data.sections.1.items.0.value', '+500')
            ->assertJsonPath('data.featured_item_ids', [$second->id, $first->id])
            ->assertJsonPath('data.images.0.upload_id', $gallery->id)
            ->assertJsonPath('data.seo_title', 'بيلابي')
            ->assertJsonPath('data.updated_at', '2027-03-10T09:00:00Z');
        $this->assertNotEmpty($response->json('data.sections.1.id'));
        $this->assertSame($response->json('data'), $this->getJson(self::URL)->json('data'));
        $this->getJson('/api/v1/site/pages/about')->assertJsonPath('data.title', 'من نحن');
    }

    public function test_what_is_left_out_is_removed(): void
    {
        $this->save([
            'sections' => [['id' => 'a', 'type' => 'text'], ['id' => 'b', 'type' => 'text']],
            'featured_item_ids' => [$this->product()->id],
            'images' => [['upload_id' => $this->image()->id]],
            'seo_title' => 'عنوان',
        ])->assertOk();

        $this->save(['sections' => [['id' => 'b', 'type' => 'cta']]])->assertOk()
            ->assertJsonCount(1, 'data.sections')
            ->assertJsonPath('data.sections.0.id', 'b')
            ->assertJsonPath('data.featured_item_ids', [])
            ->assertJsonPath('data.images', [])
            ->assertJsonPath('data.seo_title', null);
    }

    public function test_sections_without_an_order_stay_as_they_were_sent(): void
    {
        $response = $this->save(['sections' => [['id' => 'b', 'type' => 'text'], ['id' => 'a', 'type' => 'text']]])->assertOk();

        $this->assertSame(['b', 'a'], $response->json('data.sections.*.id'));
        $this->assertSame([1, 2], $response->json('data.sections.*.order'));
    }

    public function test_a_change_is_logged_and_saving_the_same_is_not(): void
    {
        $page = $this->page([
            'title' => 'أهلًا',
            'sections' => [['id' => 'a', 'type' => 'hero', 'title' => 'قديم', 'button' => ['label' => 'اتصل', 'href' => 'tel:+963944000000']], ['id' => 'b', 'type' => 'text']],
            'images' => [['upload_id' => $this->image()->id], ['upload_id' => $this->image()->id]],
        ]);
        $this->putJson(self::URL, $page)->assertOk();

        $log = AuditLog::query()->where('action', AuditAction::SitePageUpdate)->sole();
        $this->assertSame($this->it->id, $log->user_id);
        $this->assertSame('الرئيسية', $log->before['title'] ?? null);
        $this->assertSame('قديم', $log->after['sections'][0]['title'] ?? null);

        $this->travel(1)->hours();
        $this->putJson(self::URL, $page)->assertOk()->assertJsonPath('data.updated_at', '2027-03-10T09:00:00Z');
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::SitePageUpdate)->count());

        // The order alone is a change.
        $this->putJson(self::URL, [...$page, 'images' => array_reverse($page['images'])])->assertOk()
            ->assertJsonPath('data.images.0.upload_id', $page['images'][1]['upload_id'])
            ->assertJsonPath('data.updated_at', '2027-03-10T10:00:00Z');
        $this->putJson(self::URL, [...$page, 'sections' => array_reverse($page['sections'])])->assertOk()
            ->assertJsonPath('data.sections.0.id', 'b');
        $this->assertSame(3, AuditLog::query()->where('action', AuditAction::SitePageUpdate)->count());
    }

    public function test_an_image_of_the_page_stays_when_a_colleague_saves_it(): void
    {
        [$inSection, $inGallery] = [$this->image(), $this->image()];
        $page = $this->page([
            'sections' => [['id' => 'a', 'type' => 'image_text', 'image' => ['upload_id' => $inSection->id]]],
            'images' => [['upload_id' => $inGallery->id]],
        ]);
        $this->putJson(self::URL, $page)->assertOk();

        $this->signIn(User::factory()->withRole(SystemRole::It)->create());
        $this->putJson(self::URL, [...$page, 'title' => 'جديد'])->assertOk()->assertJsonPath('data.sections.0.image.upload_id', $inSection->id);
        // It is on the other page, not on this one.
        $this->putJson('/api/v1/site/pages/about', $page)->assertUnprocessable()
            ->assertJsonValidationErrors(['sections.0.image.upload_id', 'images.0.upload_id']);
    }

    public function test_an_image_for_another_purpose_or_of_another_user_is_refused(): void
    {
        $task = $this->image(['purpose' => UploadPurpose::TaskAttachment]);
        $foreign = $this->image(['user_id' => User::factory()]);

        $this->save([
            'sections' => [['type' => 'hero', 'image' => ['upload_id' => $task->id]]],
            'images' => [['upload_id' => $foreign->id]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['sections.0.image.upload_id', 'images.0.upload_id']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('hiddenItems')]
    public function test_only_a_product_on_the_website_is_featured(array $attributes): void
    {
        $item = $this->product($attributes);

        $this->save(['featured_item_ids' => [$this->product()->id, $item->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['featured_item_ids.1']);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function hiddenItems(): array
    {
        return [
            'not on the website' => [['show_on_site' => false]],
            'inactive' => [['is_active' => false]],
            'a sample' => [['type' => 'SAMPLE']],
        ];
    }

    public function test_an_item_that_left_the_website_later_can_be_saved_again(): void
    {
        $item = $this->product();
        $this->save(['featured_item_ids' => [$item->id]])->assertOk();
        $item->forceFill(['show_on_site' => false])->save();

        $this->save(['title' => 'جديد', 'featured_item_ids' => [$item->id]])->assertOk()->assertJsonPath('data.featured_item_ids', [$item->id]);
        $this->save(['featured_item_ids' => []])->assertOk();
        $this->save(['featured_item_ids' => [$item->id]])->assertUnprocessable();
    }

    #[DataProvider('links')]
    public function test_a_button_leads_only_to_a_safe_link(string $href, bool $isSafe): void
    {
        $response = $this->save(['sections' => [['type' => 'cta', 'button' => ['label' => 'اضغط', 'href' => $href]]]]);

        $isSafe
            ? $response->assertOk()->assertJsonPath('data.sections.0.button.href', $href)
            : $response->assertUnprocessable()->assertJsonValidationErrors(['sections.0.button.href']);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function links(): array
    {
        return [
            'https' => ['https://example.com/a?b=1', true],
            'http' => ['http://example.com', true],
            'mail' => ['mailto:info@example.com', true],
            'phone' => ['tel:+963944000000', true],
            'a path' => ['/products', true],
            'the home page' => ['/', true],
            'an anchor' => ['#contact', true],
            'a script' => ['javascript:alert(1)', false],
            'a script in capitals' => ['JavaScript:alert(1)', false],
            'a script after a new line' => ["#a\njavascript:alert(1)", false],
            'data' => ['data:text/html,x', false],
            'a host without a scheme' => ['//evil.example', false],
            'a host after a backslash' => ['/\\evil.example', false],
            'a word' => ['products', false],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('invalidPages')]
    public function test_a_wrong_page_is_refused(array $changes, string $field): void
    {
        $this->save($changes)->assertUnprocessable()->assertJsonValidationErrors([$field]);

        $this->assertSame('الرئيسية', SitePage::query()->where('slug', 'home')->sole()->title);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPages(): array
    {
        $section = fn (array $section): array => ['sections' => [['type' => 'text', ...$section]]];

        return [
            'no title' => [['title' => null], 'title'],
            'a long title' => [['title' => str_repeat('ا', 201)], 'title'],
            'no sections' => [['sections' => null], 'sections'],
            'too many sections' => [['sections' => array_fill(0, 31, ['type' => 'text'])], 'sections'],
            'an unknown type' => [$section(['type' => 'video']), 'sections.0.type'],
            'the same id twice' => [['sections' => [['id' => 'a', 'type' => 'text'], ['id' => 'a', 'type' => 'text']]], 'sections.0.id'],
            'a long body' => [$section(['body' => str_repeat('ا', 10001)]), 'sections.0.body'],
            'an empty button' => [$section(['button' => []]), 'sections.0.button'],
            'a button without a link' => [$section(['button' => ['label' => 'اضغط']]), 'sections.0.button.href'],
            'a button without a label' => [$section(['button' => ['href' => '/']]), 'sections.0.button.label'],
            'an empty image' => [$section(['image' => []]), 'sections.0.image'],
            'numbers in a text' => [$section(['items' => [['label' => 'a', 'value' => '1']]]), 'sections.0.items'],
            'too many numbers' => [$section(['type' => 'stats', 'items' => array_fill(0, 13, ['label' => 'a', 'value' => '1'])]), 'sections.0.items'],
            'a number without a value' => [$section(['type' => 'stats', 'items' => [['label' => 'a']]]), 'sections.0.items.0.value'],
            'the same item twice' => [['featured_item_ids' => [1, 1]], 'featured_item_ids.0'],
            'too many items' => [['featured_item_ids' => range(1, 13)], 'featured_item_ids'],
            'an unknown item' => [['featured_item_ids' => [999]], 'featured_item_ids.0'],
            'a long description' => [['seo_description' => str_repeat('ا', 501)], 'seo_description'],
        ];
    }

    public function test_the_page_takes_the_same_queries_however_much_it_holds(): void
    {
        $sections = fn (int $count): array => array_map(fn (): array => ['type' => 'hero', 'image' => ['upload_id' => $this->image()->id]], range(1, $count));
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };

        $this->save(['sections' => $sections(1), 'images' => [['upload_id' => $this->image()->id]]])->assertOk();
        $queries();
        $few = $queries();
        $this->save(['sections' => $sections(5), 'images' => [['upload_id' => $this->image()->id], ['upload_id' => $this->image()->id]]])->assertOk();

        $this->assertSame($few, $queries());
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function page(array $changes = []): array
    {
        return ['title' => 'الرئيسية', 'sections' => [], ...$changes];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return TestResponse<Response>
     */
    private function save(array $changes): TestResponse
    {
        return $this->putJson(self::URL, $this->page($changes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function image(array $attributes = []): Upload
    {
        return Upload::factory()->create(['user_id' => $this->it->id, 'purpose' => UploadPurpose::SiteImage, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(array $attributes = []): Item
    {
        return Item::factory()->create(['is_active' => true, 'show_on_site' => true, ...$attributes]);
    }

    private function signIn(User $user): void
    {
        Auth::forgetGuards();
        Once::flush();
        $this->actingAs($user, 'clerk');
    }
}
