<?php

namespace Tests\Feature\Http\Controllers\Reports;

use App\Enums\DeliveryStatus;
use App\Enums\SystemRole;
use App\Enums\VisitVerification;
use App\Models\Agent;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Governorate;
use App\Models\Item;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitItem;
use App\Models\VisitPoint;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Excel as ExcelFormat;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/reports';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutContractFields('data.rows.*._kind', 'data.rows.*._reverses_id');
        $this->signIn(SystemRole::Executive);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/agent-sales')->assertUnauthorized();
    }

    /**
     * @param  list<string>  $open
     */
    #[DataProvider('roles')]
    public function test_each_role_lists_and_opens_its_own_reports(SystemRole $role, array $open): void
    {
        $this->signIn($role, $role === SystemRole::Agent ? ['agent_id' => Agent::factory()] : []);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.key', $open);

        foreach (['agent-sales', 'receivables', 'rep-visits', 'sample-distribution'] as $key) {
            $this->getJson(self::URL."/{$key}")->assertStatus(in_array($key, $open, true) ? 200 : 403);
        }
    }

    /**
     * @return array<string, array{SystemRole, list<string>}>
     */
    public static function roles(): array
    {
        return [
            'executive' => [SystemRole::Executive, ['agent-sales', 'receivables', 'rep-visits', 'sample-distribution']],
            'accounting' => [SystemRole::Accounting, ['agent-sales', 'receivables']],
            'agent' => [SystemRole::Agent, ['agent-sales', 'receivables']],
            'supervisor' => [SystemRole::Supervisor, ['rep-visits', 'sample-distribution']],
            'IT' => [SystemRole::It, []],
        ];
    }

    public function test_an_unknown_report_receives_a_404(): void
    {
        $this->getJson(self::URL.'/ghosts')->assertNotFound();
    }

    public function test_a_filter_the_report_does_not_take_is_refused(): void
    {
        $this->getJson(self::URL)->assertJsonPath('data.1', ['key' => 'receivables', 'title' => 'المستحقات والتحصيل', 'filters' => ['from', 'to', 'agent_id']]);

        $this->getJson(self::URL.'/receivables?rep_id=1&governorate_id=1')->assertUnprocessable()->assertJsonValidationErrors(['rep_id', 'governorate_id']);
        $this->getJson(self::URL.'/rep-visits?agent_id=1&from=2027-03-02&to=2027-03-01&format=csv')->assertUnprocessable()
            ->assertJsonValidationErrors(['agent_id', 'to', 'format']);
    }

    public function test_sales_add_up_by_agent_and_item_less_what_came_back(): void
    {
        [$first, $second] = [Agent::factory()->create(['name' => 'ألف']), Agent::factory()->create(['name' => 'باء'])];
        $serum = Batch::factory()->create(['item_id' => Item::factory()->create(['name' => 'سيروم'])]);
        $customer = Customer::factory()->create(['agent_id' => $first->id]);
        $this->sale($customer, $serum, 10, ['returned_accepted' => 2, 'returned_pending' => 1]);
        $this->sale($customer, $serum, 5, ['unit_price' => '20.00'], ['status' => DeliveryStatus::WrittenOff]);
        $this->sale($customer, $serum, 7, delivery: ['status' => DeliveryStatus::Cancelled]);
        // February's last second in Damascus.
        $this->sale($customer, $serum, 3, delivery: ['delivered_at' => '2027-02-28 20:59:59']);
        $other = Customer::factory()->create(['agent_id' => $second->id]);
        $this->sale($other, $serum, 1, delivery: ['delivered_at' => '2027-02-28 21:00:00']);
        $rows = [
            ['agent' => 'ألف', 'item' => 'سيروم', 'quantity' => 15, 'returned' => 2, 'value' => '180.00'],
            ['agent' => 'باء', 'item' => 'سيروم', 'quantity' => 1, 'returned' => 0, 'value' => '10.00'],
        ];
        $url = self::URL.'/agent-sales';

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.is_final', null)
            ->assertJsonPath('data.columns.*.key', ['agent', 'item', 'quantity', 'returned', 'value'])
            ->assertJsonPath('data.rows', $rows)
            ->assertJsonPath('data.totals', ['quantity' => 16, 'returned' => 2, 'value' => '190.00']);
        $this->getJson("{$url}?agent_id={$second->id}")->assertJsonPath('data.rows', [$rows[1]]);
        $this->getJson("{$url}?governorate_id={$other->governorate_id}")->assertJsonPath('data.rows', [$rows[1]]);
        $this->getJson("{$url}?to=2027-02-28")->assertJsonPath('data.rows.*.quantity', [3]);

        $this->signIn(SystemRole::Agent, ['agent_id' => $second->id]);
        $this->getJson($url)->assertJsonPath('data.rows', [$rows[1]]);
        $this->getJson("{$url}?agent_id={$first->id}")->assertOk()->assertJsonPath('data.rows', []);
    }

    public function test_receivables_have_the_figures_of_their_page(): void
    {
        $agent = Agent::factory()->create(['name' => 'ألف']);
        $customer = Customer::factory()->create(['agent_id' => $agent->id]);
        Delivery::factory()->create(['customer_id' => $customer->id, 'expected_payment_date' => '2027-03-05', 'estimated_value' => '75.00', 'status' => DeliveryStatus::Paid]);
        Delivery::factory()->create(['customer_id' => $customer->id, 'expected_payment_date' => '2027-03-08', 'estimated_value' => '25.00']);
        Delivery::factory()->create(['expected_payment_date' => '2027-02-08', 'estimated_value' => '50.00']);

        foreach (['', '?from=2027-02-01', "?agent_id={$agent->id}"] as $query) {
            $page = $this->getJson("/api/v1/receivables{$query}")->assertOk();
            $fields = ['due_value', 'paid_value', 'collection_rate_pct', 'overdue_value', 'overdue_deliveries'];

            $report = $this->getJson(self::URL."/receivables{$query}")->assertOk()
                ->assertJsonPath('data.columns.*.key', ['agent', ...$fields])
                ->assertJsonPath('data.rows.*.agent', $page->json('data.*.agent.name'));

            foreach ($fields as $field) {
                $report->assertJsonPath("data.rows.*.{$field}", $page->json("data.*.{$field}"));
            }

            foreach (['due_value', 'paid_value', 'overdue_value', 'collection_rate_pct'] as $field) {
                $report->assertJsonPath("data.totals.{$field}", $page->json("totals.{$field}"));
            }
        }

        $this->signIn(SystemRole::Agent, ['agent_id' => $agent->id]);
        $this->getJson(self::URL.'/receivables')->assertJsonPath('data.rows.*.agent', ['ألف']);
    }

    public function test_visits_and_samples_leave_out_the_open_and_the_rejected(): void
    {
        [$first, $second] = [User::factory()->rep()->create(['name' => 'ألف']), User::factory()->rep()->create(['name' => 'باء'])];
        $governorate = Governorate::factory()->create();
        $second->governorates()->attach($governorate);
        [$point, $far] = [VisitPoint::factory()->create(), VisitPoint::factory()->create(['governorate_id' => $governorate->id])];
        $sample = Batch::factory()->create(['item_id' => Item::factory()->sample()->create(['name' => 'عينة'])]);
        $this->visit($first, $point, $sample, 2, ['verification_status' => VisitVerification::Confirmed]);
        $this->visit($first, $point, $sample, 3, ['verification_status' => VisitVerification::Flagged, 'met' => false]);
        $this->visit($first, $point, $sample, 4, ['verification_status' => VisitVerification::Rejected]);
        $this->visit($first, $point, $sample, 5, ['ended_at' => null]);
        $this->visit($first, $point, $sample, 6, ['started_at' => '2027-02-10 09:00:00']);
        $this->visit($second, $point, $sample, 1);
        $this->visit($second, $far, $sample, 1);
        $visits = [
            ['rep' => 'ألف', 'visits' => 2, 'met' => 1, 'confirmed' => 1, 'flagged' => 1, 'points' => 1],
            ['rep' => 'باء', 'visits' => 2, 'met' => 2, 'confirmed' => 0, 'flagged' => 0, 'points' => 2],
        ];
        $samples = [
            ['rep' => 'ألف', 'item' => 'عينة', 'quantity' => 5, 'visits' => 2],
            ['rep' => 'باء', 'item' => 'عينة', 'quantity' => 2, 'visits' => 2],
        ];

        $this->getJson(self::URL.'/rep-visits')->assertOk()
            ->assertJsonPath('data.columns.*.key', ['rep', 'visits', 'met', 'confirmed', 'flagged', 'points'])
            ->assertJsonPath('data.rows', $visits)
            // The two share a point.
            ->assertJsonPath('data.totals', ['visits' => 4, 'met' => 3, 'confirmed' => 1, 'flagged' => 1, 'points' => 2]);
        $this->getJson(self::URL.'/sample-distribution')->assertOk()
            ->assertJsonPath('data.columns.*.key', ['rep', 'item', 'quantity', 'visits'])
            ->assertJsonPath('data.rows', $samples)
            ->assertJsonPath('data.totals', ['quantity' => 7, 'visits' => 4]);
        $this->getJson(self::URL."/rep-visits?rep_id={$first->id}")->assertJsonPath('data.rows', [$visits[0]]);
        $this->getJson(self::URL."/sample-distribution?rep_id={$first->id}")->assertJsonPath('data.rows', [$samples[0]]);
        $this->getJson(self::URL."/rep-visits?governorate_id={$governorate->id}")->assertJsonPath('data.rows.*.visits', [1]);
        $this->getJson(self::URL."/sample-distribution?governorate_id={$governorate->id}")->assertJsonPath('data.rows.*.quantity', [1]);

        $this->signIn(SystemRole::Supervisor)->governorates()->attach($governorate);
        $this->getJson(self::URL.'/rep-visits')->assertJsonPath('data.rows', [$visits[1]]);
        $this->getJson(self::URL.'/sample-distribution')->assertJsonPath('data.rows', [$samples[1]]);
    }

    public function test_a_visit_that_hands_out_two_items_counts_once_in_the_total(): void
    {
        $visit = $this->visit(User::factory()->rep()->create(), VisitPoint::factory()->create(), Batch::factory()->create(), 1);
        VisitItem::factory()->create(['visit_id' => $visit->id]);

        $this->getJson(self::URL.'/sample-distribution')->assertOk()->assertJsonCount(2, 'data.rows')->assertJsonPath('data.totals.visits', 1);
    }

    public function test_a_report_is_downloaded_as_a_sheet_and_a_pdf(): void
    {
        $customer = Customer::factory()->create(['agent_id' => Agent::factory()->create(['name' => '<b>ألف</b>'])]);
        $this->sale($customer, Batch::factory()->create(['item_id' => Item::factory()->create(['name' => 'سيروم'])]), 4);

        $sheet = $this->get(self::URL.'/agent-sales?format=xlsx')->assertOk();
        $this->assertStringContainsString('agent-sales-20270310.xlsx', (string) $sheet->headers->get('Content-Disposition'));
        $path = tempnam(sys_get_temp_dir(), 'report');
        file_put_contents($path, $sheet->streamedContent());
        $cells = IOFactory::createReader(ExcelFormat::XLSX)->load($path)->getActiveSheet()->toArray(formatData: false);
        unlink($path);
        $this->assertSame(['الفترة', '2027-03-01 — 2027-03-31'], array_slice($cells[1], 0, 2));
        $this->assertContains(['<b>ألف</b>', 'سيروم', 4, 0, 40.0], $cells);

        $pdf = $this->get(self::URL.'/agent-sales?format=pdf')->assertOk();
        $this->assertStringContainsString('agent-sales-20270310.pdf', (string) $pdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $pdf->streamedContent());
    }

    public function test_a_report_takes_as_many_queries_however_long_it_is(): void
    {
        $record = function (): void {
            $this->sale(Customer::factory()->create(), Batch::factory()->create(), 1);
            $this->visit(User::factory()->rep()->create(), VisitPoint::factory()->create(), Batch::factory()->create(), 1);
        };
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();

            foreach (['agent-sales', 'receivables', 'rep-visits', 'sample-distribution'] as $key) {
                $this->getJson(self::URL."/{$key}")->assertOk();
            }

            return count(DB::getQueryLog());
        };
        $record();
        $count();
        $short = $count();

        $record();
        $record();

        $this->assertSame($short, $count());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function signIn(SystemRole $role, array $attributes = []): User
    {
        Auth::forgetGuards();
        $user = User::factory()->withRole($role)->create($attributes);
        $this->actingAs($user, 'clerk');

        return $user;
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $delivery
     */
    private function sale(Customer $customer, Batch $batch, int $quantity, array $line = [], array $delivery = []): void
    {
        DeliveryLine::factory()->create([
            'delivery_id' => Delivery::factory()->create(['customer_id' => $customer->id, ...$delivery]),
            'batch_id' => $batch->id,
            'quantity' => $quantity,
            ...$line,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function visit(User $rep, VisitPoint $point, Batch $batch, int $quantity, array $attributes = []): Visit
    {
        $visit = Visit::factory()->create(['rep_id' => $rep->id, 'visit_point_id' => $point->id, 'ended_at' => now()->addMinutes(20), ...$attributes]);
        VisitItem::factory()->create(['visit_id' => $visit->id, 'batch_id' => $batch->id, 'quantity' => $quantity]);

        return $visit;
    }
}
