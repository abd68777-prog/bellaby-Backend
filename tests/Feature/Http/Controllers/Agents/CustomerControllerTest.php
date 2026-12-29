<?php

namespace Tests\Feature\Http\Controllers\Agents;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Governorate;
use App\Models\User;
use App\Models\VisitPoint;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class CustomerControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/customers';

    private const string SUGGESTIONS = '/api/v1/customers/link-suggestions';

    private Agent $agent;

    private Governorate $aleppo;

    private Governorate $homs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = Agent::query()->sole();
        $this->aleppo = Governorate::factory()->create(['name' => 'حلب']);
        $this->homs = Governorate::factory()->create(['name' => 'حمص']);
        $this->agent->governorates()->attach($this->aleppo);
        $this->signIn($this->agentUser);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->getJson(self::SUGGESTIONS)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->patchJson(self::URL.'/1')->assertUnauthorized();
    }

    public function test_the_sales_manager_reads_and_receives_a_403_on_changes(): void
    {
        $customer = $this->customer();
        $this->signIn(User::factory()->withRole(SystemRole::SalesManager)->create());

        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::URL."/{$customer->id}")->assertOk();
        $this->postJson(self::URL)->assertForbidden();
        $this->patchJson(self::URL."/{$customer->id}")->assertForbidden();
        $this->getJson(self::SUGGESTIONS)->assertForbidden();

        $this->signIn($this->logistics);
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_an_agent_adds_a_customer_with_a_201(): void
    {
        $response = $this->add(['name' => 'صيدلية الأمل'])->assertCreated()
            ->assertJsonPath('data.name', 'صيدلية الأمل')
            ->assertJsonPath('data.normalized_name', 'صيدليه الامل')
            ->assertJsonPath('data.governorate.name', 'حلب')
            ->assertJsonPath('data.agent.name', 'وكالة النور')
            ->assertJsonPath('data.created_by.id', $this->agentUser->id)
            ->assertJsonPath('data.visit_point', null)
            ->assertJsonPath('data.unpaid_value', '0.00')
            ->assertJsonPath('data.first_delivery_at', null);

        $audit = AuditLog::query()->where('action', AuditAction::CustomerCreate)->sole();
        $this->assertSame($response->json('data.id'), (int) $audit->entity_id);
        $this->assertSame('صيدلية الأمل', $audit->after['name']);
    }

    public function test_the_input_is_checked(): void
    {
        $this->withoutContractCheck()->postJson(self::URL)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'governorate_id', 'phone', 'address']);

        $this->add(['governorate_id' => $this->homs->id, 'phone' => '0933'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['governorate_id', 'phone']);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_one_agent_has_a_name_once_and_another_agent_may_have_it_too(): void
    {
        Customer::factory()->create(['name' => 'صيدلية الأمل', 'governorate_id' => $this->aleppo->id]);
        $this->add(['name' => 'صيدلية الأمل'])->assertCreated();

        $this->add(['name' => 'صيدليه  الامل'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'customer_duplicate_name')
            ->assertJsonValidationErrors(['name']);
    }

    public function test_a_customer_is_linked_to_a_visit_point_of_its_governorate(): void
    {
        $point = $this->point('صيدلية الأمل');

        $response = $this->add(['link_visit_point_id' => $point->id])->assertCreated()
            ->assertJsonPath('data.visit_point_id', $point->id)
            ->assertJsonPath('data.visit_point.name', 'صيدلية الأمل')
            ->assertJsonPath('data.visit_point.type.id', $point->type_id);

        // Left out the link stays; sent as null it goes.
        $url = self::URL.'/'.$response->json('data.id');
        $this->patchJson($url, ['address' => 'العزيزية'])->assertOk()->assertJsonPath('data.visit_point_id', $point->id);
        $this->patchJson($url, ['link_visit_point_id' => null])
            ->assertOk()->assertJsonPath('data.visit_point_id', null);
    }

    public function test_a_point_that_cannot_be_linked_is_refused(): void
    {
        $taken = $this->point('مشغولة');
        $this->customer(['visit_point_id' => $taken->id]);
        $disabled = $this->point('معطلة', ['status' => VisitPointStatus::Disabled]);
        $elsewhere = $this->point('بحمص', ['governorate_id' => $this->homs->id]);
        $rejected = $this->point('مرفوضة', ['review_state' => VisitPointReviewState::Rejected]);

        foreach ([$taken->id, $disabled->id, $elsewhere->id, $rejected->id, 999] as $id) {
            $this->add(['name' => "زبون {$id}", 'link_visit_point_id' => $id])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['link_visit_point_id']);
        }

        $this->assertDatabaseCount('customers', 1);
    }

    public function test_a_linked_customer_cannot_move_away_from_its_point(): void
    {
        $this->agent->governorates()->attach($this->homs);
        $point = $this->point('صيدلية الأمل');
        $customer = $this->customer(['visit_point_id' => $point->id]);

        $this->patchJson(self::URL."/{$customer->id}", ['governorate_id' => $this->homs->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['link_visit_point_id']);

        $this->assertSame($this->aleppo->id, $customer->refresh()->governorate_id);
    }

    public function test_a_customer_stays_editable_after_the_agency_left_its_governorate(): void
    {
        $customer = $this->customer();
        $this->agent->governorates()->detach($this->aleppo);
        $url = self::URL."/{$customer->id}";

        $this->patchJson($url, ['governorate_id' => $this->aleppo->id, 'phone' => '+963944000111'])->assertOk();
        $this->patchJson($url, ['governorate_id' => $this->homs->id])->assertUnprocessable()->assertJsonValidationErrors(['governorate_id']);
    }

    public function test_changes_are_saved_and_audited_once(): void
    {
        $customer = $this->customer(['name' => 'صيدلية الأمل']);
        $this->customer(['name' => 'صيدلية النور']);
        $url = self::URL."/{$customer->id}";

        $this->patchJson($url, ['phone' => '+963944000111'])->assertOk()->assertJsonPath('data.phone', '+963944000111');
        $this->patchJson($url, ['phone' => '+963944000111', 'name' => 'صيدلية الأمل'])->assertOk();
        $this->patchJson($url, ['name' => 'صيدلية النور'])->assertUnprocessable()->assertJsonPath('code', 'customer_duplicate_name');

        $audit = AuditLog::query()->where('action', AuditAction::CustomerUpdate)->sole();
        $this->assertSame(['phone' => '+963944000111'], $audit->after);
    }

    public function test_an_agent_sees_only_its_own_customers(): void
    {
        $mine = $this->customer();
        $other = Customer::factory()->create(['governorate_id' => $this->aleppo->id]);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson(self::URL."?agent_id={$other->agent_id}")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::URL."/{$other->id}")->assertNotFound();
        $this->withoutContractCheck()->patchJson(self::URL."/{$other->id}", ['phone' => 'x'])->assertNotFound();
    }

    public function test_the_list_is_searched_filtered_and_sorted(): void
    {
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());
        $this->travelTo('2027-03-01 10:00:00');
        $amal = $this->customer(['name' => 'صيدلية الأمل', 'last_delivery_at' => null]);
        $this->travelTo('2027-03-05 10:00:00');
        $shifa = $this->customer(['name' => 'صيدلية الشفاء', 'visit_point_id' => $this->point('الشفاء')->id]);
        $shifa->forceFill(['last_delivery_at' => now()])->save();
        $far = Customer::factory()->create(['name' => 'صيدلية بعيدة', 'governorate_id' => $this->homs->id]);

        $ids = fn (string $query): array => array_column($this->getJson(self::URL.$query)->assertOk()->json('data'), 'id');

        $this->assertSame([$amal->id, $shifa->id, $far->id], $ids(''));
        $this->assertSame([$amal->id], $ids('?q=الامل'));
        $this->assertSame([$far->id], $ids("?governorate_id={$this->homs->id}"));
        $this->assertSame([$far->id], $ids("?agent_id={$far->agent_id}"));
        $this->assertSame([$shifa->id], $ids('?linked=true'));
        $this->assertSame([$amal->id, $far->id], $ids('?linked=false'));
        $this->assertSame([$amal->id], $ids('?created_to=2027-03-01'));
        $this->assertSame([$shifa->id, $far->id], $ids('?created_from=2027-03-05'));
        $this->assertSame($shifa->id, $ids('?sort=-last_delivery_at')[0]);
        $this->assertSame($amal->id, $ids('?sort=-created_at')[2]);
    }

    public function test_the_list_asks_the_same_queries_however_long_it_is(): void
    {
        $count = function (): int {
            $this->signIn($this->agentUser->fresh());
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };

        $this->customer(['visit_point_id' => $this->point('أ')->id]);
        // The first request also fills the cache of permissions.
        $count();
        $one = $count();
        $this->customer(['visit_point_id' => $this->point('ب')->id]);
        $this->customer(['visit_point_id' => $this->point('ج')->id]);

        $this->assertSame($one, $count());
    }

    public function test_suggestions_are_the_closest_free_points_of_the_governorate(): void
    {
        $exact = $this->point('صيدلية الشفاء', ['address' => 'الجميلية']);
        $close = $this->point('الشفا');
        $this->point('صيدلية الرحمة');
        $this->point('الشفاء', ['status' => VisitPointStatus::Disabled]);
        $this->point('الشفاء', ['review_state' => VisitPointReviewState::Rejected]);
        $this->point('الشفاء', ['governorate_id' => $this->homs->id]);
        $this->customer(['visit_point_id' => $this->point('الشفاء')->id]);

        $this->suggest('الشفاء', $this->aleppo)->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.visit_point_id', $exact->id)
            ->assertJsonPath('data.0.address', 'الجميلية')
            ->assertJsonPath('data.0.created_by.id', $exact->created_by)
            ->assertJsonPath('data.1.visit_point_id', $close->id);

        // Not a governorate of the agency.
        $this->suggest('الشفاء', $this->homs)->assertOk()->assertJsonCount(0, 'data');
        $this->withoutContractCheck()->getJson(self::SUGGESTIONS)->assertUnprocessable();
    }

    public function test_at_most_three_points_are_suggested(): void
    {
        foreach (range(1, 5) as $number) {
            $this->point('الشفاء');
        }

        $this->suggest('الشفاء', $this->aleppo)->assertOk()->assertJsonCount(3, 'data');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return TestResponse<Response>
     */
    private function add(array $changes = []): TestResponse
    {
        return $this->postJson(self::URL, [
            'name' => 'صيدلية الأمل',
            'governorate_id' => $this->aleppo->id,
            'phone' => '+963933000222',
            'address' => 'الجميلية',
            ...$changes,
        ]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function suggest(string $name, Governorate $governorate): TestResponse
    {
        return $this->getJson(self::SUGGESTIONS.'?'.http_build_query(['name' => $name, 'governorate_id' => $governorate->id]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function customer(array $attributes = []): Customer
    {
        return Customer::factory()->create([
            'agent_id' => $this->agent->id,
            'governorate_id' => $this->aleppo->id,
            'created_by' => $this->agentUser->id,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function point(string $name, array $attributes = []): VisitPoint
    {
        return VisitPoint::factory()->create(['name' => $name, 'governorate_id' => $this->aleppo->id, ...$attributes]);
    }
}
