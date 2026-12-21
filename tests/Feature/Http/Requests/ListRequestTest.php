<?php

namespace Tests\Feature\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\ListUsersRequest;
use Tests\TestCase;

class ListRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->get('/api/v1/list-test', function (ListUsersRequest $request) {
            $query = $request->applySearch(User::query(), ['name', 'email']);

            return JsonResource::collection($request->paginate($request->applyPeriod($query, 'created_at')));
        });
    }

    public function test_a_list_returns_data_meta_and_links_that_keep_the_query(): void
    {
        User::factory()->count(3)->create();

        $response = $this->getJson('/api/v1/list-test?per_page=2&sort=name')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 2, 'per_page' => 2, 'total' => 3])
            ->assertJsonPath('links.prev', null);

        $this->assertStringContainsString('per_page=2&sort=name&page=2', $response->json('links.next'));
    }

    public function test_a_list_without_parameters_uses_twenty_per_page_and_the_default_sort(): void
    {
        $older = User::factory()->create(['created_at' => '2026-11-01 10:00:00']);
        $newer = User::factory()->create(['created_at' => '2026-11-02 10:00:00']);

        $this->getJson('/api/v1/list-test')
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('data.*.id', [$newer->id, $older->id]);
    }

    public function test_a_column_sorts_both_ways(): void
    {
        $omar = User::factory()->create(['name' => 'Omar']);
        $amal = User::factory()->create(['name' => 'Amal']);

        $this->getJson('/api/v1/list-test?sort=name')->assertJsonPath('data.*.id', [$amal->id, $omar->id]);
        $this->getJson('/api/v1/list-test?sort=-name')->assertJsonPath('data.*.id', [$omar->id, $amal->id]);
    }

    public function test_equal_rows_never_repeat_across_pages(): void
    {
        $users = User::factory()->count(4)->create(['name' => 'Same']);

        $first = $this->getJson('/api/v1/list-test?sort=name&per_page=2')->json('data.*.id');
        $second = $this->getJson('/api/v1/list-test?sort=name&per_page=2&page=2')->json('data.*.id');

        $this->assertSame($users->modelKeys(), [...$first, ...$second]);
    }

    public function test_a_named_sort_puts_its_group_first_then_the_newest(): void
    {
        $active = User::factory()->create();
        $olderDeactivated = User::factory()->deactivated()->create();
        $newerDeactivated = User::factory()->deactivated()->create();

        $this->getJson('/api/v1/list-test?sort=deactivated_first')
            ->assertJsonPath('data.*.id', [$newerDeactivated->id, $olderDeactivated->id, $active->id]);
    }

    public function test_the_period_covers_whole_days_in_damascus(): void
    {
        User::factory()->create(['created_at' => '2026-11-24 20:59:59']);
        $first = User::factory()->create(['created_at' => '2026-11-24 21:00:00']);
        $last = User::factory()->create(['created_at' => '2026-11-25 20:59:59']);
        User::factory()->create(['created_at' => '2026-11-25 21:00:00']);

        $this->getJson('/api/v1/list-test?from=2026-11-25&to=2026-11-25&sort=created_at')
            ->assertJsonPath('data.*.id', [$first->id, $last->id]);
    }

    public function test_search_treats_wildcards_as_plain_text(): void
    {
        $match = User::factory()->create(['name' => 'Milk 50% off']);
        User::factory()->create(['name' => 'Milk 500 off']);

        $this->getJson('/api/v1/list-test?q='.urlencode('50% o'))->assertJsonPath('data.*.id', [$match->id]);
    }

    #[DataProvider('invalidParameters')]
    public function test_an_invalid_parameter_receives_a_422(string $query, string $field, string $message): void
    {
        $this->getJson('/api/v1/list-test?'.$query)
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'البيانات المدخلة غير صحيحة.',
                'code' => 'validation_failed',
                'errors' => [$field => [$message]],
            ]);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function invalidParameters(): array
    {
        return [
            'sort outside the list' => ['sort=password', 'sort', 'القيمة المختارة في الترتيب غير مسموحة.'],
            'prefixed named sort' => ['sort=-deactivated_first', 'sort', 'القيمة المختارة في الترتيب غير مسموحة.'],
            'page size over 100' => ['per_page=101', 'per_page', 'يجب ألا يزيد عدد العناصر في الصفحة على 100.'],
            'page zero' => ['page=0', 'page', 'يجب ألا يقل رقم الصفحة عن 1.'],
            'date with time' => ['from=2026-11-25T10:00', 'from', 'يجب أن يكون تاريخ البداية بالصيغة Y-m-d.'],
            'period reversed' => ['from=2026-11-25&to=2026-11-24', 'to', 'يجب أن يكون تاريخ النهاية في تاريخ البداية أو بعده.'],
            'long search' => ['q='.str_repeat('a', 101), 'q', 'يجب ألا يزيد عدد أحرف نص البحث على 100.'],
        ];
    }
}
