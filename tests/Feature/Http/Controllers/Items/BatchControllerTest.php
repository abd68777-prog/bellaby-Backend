<?php

namespace Tests\Feature\Http\Controllers\Items;

use App\Actions\StockLedger;
use App\Enums\AuditAction;
use App\Enums\NotificationType;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Delegation;
use App\Models\Item;
use App\Models\RecallEvent;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitItem;
use App\Models\VisitPoint;
use App\Notifications\UserNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Excel as ExcelFormat;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class BatchControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/batches';

    private User $executive;

    private Batch $milk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->milk = $this->batch('milk');
        $this->signIn($this->executive);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->getJson(self::URL.'/1/recall-trace')->assertUnauthorized();
        $this->postJson(self::URL.'/1/suspend')->assertUnauthorized();
        $this->postJson(self::URL.'/1/unsuspend')->assertUnauthorized();
        $this->getJson('/api/v1/recalls')->assertUnauthorized();
    }

    public function test_each_role_receives_a_403_beyond_its_permissions(): void
    {
        $url = self::URL."/{$this->milk->id}";

        $this->signIn(User::factory()->withRole(SystemRole::SalesManager)->create());
        $this->getJson($url)->assertOk();
        $this->postJson("{$url}/suspend", ['reason' => 'x'])->assertForbidden();

        $this->signIn($this->logistics);
        $this->postJson("{$url}/unsuspend", ['reason' => 'x'])->assertForbidden();

        $this->signIn($this->agentUser);
        $this->getJson(self::URL)->assertForbidden();
        $this->getJson('/api/v1/recalls')->assertForbidden();
    }

    public function test_an_unknown_batch_receives_a_404(): void
    {
        $this->getJson(self::URL.'/999')->assertNotFound();
        $this->getJson(self::URL.'/999/recall-trace')->assertNotFound();
        $this->postJson(self::URL.'/999/suspend', ['reason' => 'x'])->assertNotFound();
        $this->postJson(self::URL.'/999/unsuspend', ['reason' => 'x'])->assertNotFound();
    }

    public function test_a_batch_shows_its_quantities_without_counting_a_unit_twice(): void
    {
        $this->signIn($this->logistics);
        $lines = [['item_id' => $this->milk->item_id, 'batch_no' => $this->milk->batch_no, 'expiry_date' => '2028-01-01', 'quantity' => 100]];
        $this->postJson('/api/v1/stock-receipts', ['location_id' => $this->warehouse->id, 'lines' => $lines])->assertCreated();
        $reversed = $this->postJson('/api/v1/stock-receipts', ['location_id' => $this->warehouse->id, 'lines' => $lines])->assertCreated()->json('data.id');
        $this->signIn($this->executive);
        $this->postJson("/api/v1/stock-receipts/{$reversed}/reverse", ['reason' => 'x'])->assertOk();
        $this->move($this->milk, $this->warehouse, $this->store, 10);
        $this->hold(30);

        $this->getJson(self::URL."/{$this->milk->id}")->assertOk()
            ->assertJsonPath('data.received_total', 100)
            ->assertJsonPath('data.warehouse_on_hand', 60)
            ->assertJsonPath('data.on_hand_total', 70)
            ->assertJsonPath('data.in_transit_total', 30)
            ->assertJsonPath('data.days_to_expiry', 297)
            ->assertJsonPath('data.suspended_at', null);
    }

    public function test_the_list_is_filtered_and_ordered_by_expiry(): void
    {
        $soap = $this->batch('soap', '2027-06-01');
        $this->receive($this->milk, $this->store, 5);
        $this->receive($soap, $this->warehouse, 5);
        $ids = fn (string $query = ''): array => $this->getJson(self::URL.$query)->assertOk()->json('data.*.id');

        $this->assertSame([$soap->id, $this->milk->id], $ids());
        $this->assertSame([$soap->id], $ids('?q=soa'));
        $this->assertSame([$this->milk->id], $ids("?item_id={$this->milk->item_id}"));
        $this->assertSame([$soap->id], $ids('?batch_no=SOAP-2027-06-01'));
        $this->assertSame([$soap->id], $ids('?in_warehouse=true'));
        $this->assertSame([$this->milk->id], $ids('?in_warehouse=false'));
        $this->assertSame([$soap->id, $this->milk->id], $ids('?in_stock=true'));
        $this->assertSame([], $ids('?in_stock=false'));
        $this->assertSame([], $ids('?status=SUSPENDED'));
    }

    public function test_the_list_takes_no_more_queries_for_more_batches(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $this->suspend($this->milk);
        $count(); // The first request also loads the permissions.
        $one = $count();
        $this->suspend($this->batch('soap'));
        $this->batch('oil');

        $this->assertSame($one, $count());
    }

    public function test_a_suspension_is_recorded_and_its_lifting_keeps_the_history(): void
    {
        $url = self::URL."/{$this->milk->id}";

        $this->postJson("{$url}/unsuspend", ['reason' => 'x'])->assertConflict()->assertJsonPath('code', 'batch_not_suspended');
        $this->postJson("{$url}/suspend")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->suspend($this->milk, 'شكوى')->assertOk()
            ->assertJsonPath('data.status', 'SUSPENDED')
            ->assertJsonPath('data.suspended_reason', 'شكوى')
            ->assertJsonPath('data.suspended_by.id', $this->executive->id);
        $this->suspend($this->milk)->assertConflict()->assertJsonPath('code', 'batch_already_suspended');
        $this->postJson("{$url}/unsuspend", ['reason' => 'سليمة'])->assertOk()
            ->assertJsonPath('data.status', 'ACTIVE')
            ->assertJsonPath('data.suspended_reason', null)
            ->assertJsonPath('data.suspended_by', null);
        $this->suspend($this->milk, 'ثانية')->assertJsonPath('data.suspended_reason', 'ثانية');

        $this->getJson("/api/v1/recalls?batch_id={$this->milk->id}")->assertOk()
            ->assertJsonPath('data.*.type', ['SUSPEND', 'UNSUSPEND', 'SUSPEND'])
            ->assertJsonPath('data.*.reason', ['ثانية', 'سليمة', 'شكوى'])
            ->assertJsonPath('data.0.on_behalf_of', null);
        $this->assertSame(
            [AuditAction::BatchSuspend, AuditAction::BatchUnsuspend, AuditAction::BatchSuspend],
            AuditLog::query()->orderBy('id')->get()->pluck('action')->all(),
        );
    }

    public function test_a_delegate_lifts_a_suspension_on_behalf_of_the_executive(): void
    {
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $this->logistics->id, 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-11']);
        $this->signIn($this->logistics);
        $this->suspend($this->milk);

        $this->postJson(self::URL."/{$this->milk->id}/unsuspend", ['reason' => 'x'])->assertOk();

        $event = RecallEvent::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame($this->executive->id, $event->on_behalf_of_id);
        $this->assertSame($this->executive->id, AuditLog::query()->orderByDesc('id')->firstOrFail()->on_behalf_of_id);
    }

    public function test_those_who_hold_the_batch_are_told_even_when_all_of_it_is_held(): void
    {
        Notification::fake();
        $this->receive($this->milk, $this->store, 4);
        $this->hold(4, $this->store);
        $this->receive($this->sample('soap'), $this->bag, 4);

        $this->suspend($this->milk)->assertOk();

        Notification::assertSentTo($this->agentUser, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::BatchSuspended);
        Notification::assertNotSentTo([$this->rep, $this->logistics], UserNotification::class);
    }

    public function test_a_suspended_batch_is_refused_a_transfer_while_one_on_its_way_can_be_cancelled(): void
    {
        $this->receive($this->milk, $this->warehouse, 10);
        $this->signIn($this->logistics);
        $send = fn (): TestResponse => $this->postJson('/api/v1/transfers', [
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $this->store->id,
            'lines' => [['item_id' => $this->milk->item_id, 'batch_id' => $this->milk->id, 'quantity' => 1]],
        ]);
        $id = $send()->assertCreated()->json('data.id');
        $this->suspend($this->milk);

        $send()->assertUnprocessable()->assertJsonPath('code', 'batch_suspended');
        $this->postJson("/api/v1/transfers/{$id}/cancel", ['reason' => 'x'])->assertOk();
    }

    public function test_the_trace_lists_who_holds_the_batch(): void
    {
        $this->receive($this->milk, $this->warehouse, 10);
        $this->receive($this->milk, $this->store, 3);
        $this->hold(4);
        $this->suspend($this->milk);

        $this->getJson(self::URL."/{$this->milk->id}/recall-trace")->assertOk()
            ->assertJsonPath('data.holders.0.location.name', 'وكالة النور')
            ->assertJsonPath('data.holders.0.on_hand', 3)
            ->assertJsonPath('data.holders.1.location.name', 'المستودع الرئيسي')
            ->assertJsonPath('data.holders.1.on_hand', 6)
            ->assertJsonPath('data.holders.1.in_transit', 4)
            ->assertJsonPath('data.customer_deliveries', [])
            ->assertJsonPath('data.batch.id', $this->milk->id);
    }

    public function test_the_trace_lists_what_visits_handed_out(): void
    {
        $rep = User::factory()->rep()->create(['name' => 'سامر']);
        $point = VisitPoint::factory()->create(['name' => 'صيدلية الشفاء']);
        $visit = fn (?string $endedAt): Visit => Visit::factory()->create(['rep_id' => $rep->id, 'visit_point_id' => $point->id, 'ended_at' => $endedAt]);
        VisitItem::factory()->create(['visit_id' => $visit('2027-03-10 08:00:00')->id, 'batch_id' => $this->milk->id, 'quantity' => 3, 'after_suspension' => true]);
        // Still in the bag: the visit runs.
        VisitItem::factory()->create(['visit_id' => $visit(null)->id, 'batch_id' => $this->milk->id]);

        $this->getJson(self::URL."/{$this->milk->id}/recall-trace")->assertOk()
            ->assertJsonCount(1, 'data.visit_distributions')
            ->assertJsonPath('data.visit_distributions.0.rep.name', 'سامر')
            ->assertJsonPath('data.visit_distributions.0.visit_point_name', 'صيدلية الشفاء')
            ->assertJsonPath('data.visit_distributions.0.quantity', 3)
            ->assertJsonPath('data.visit_distributions.0.at', '2027-03-10T08:00:00Z')
            ->assertJsonPath('data.visit_distributions.0.after_suspension', true);
    }

    public function test_the_trace_is_downloaded_as_a_sheet_and_a_pdf(): void
    {
        $item = Item::factory()->create(['name' => 'حليب']);
        $batch = Batch::factory()->create(['item_id' => $item->id, 'batch_no' => '=1/2']);
        $this->receive($batch, $this->warehouse, 10);
        $url = self::URL."/{$batch->id}/recall-trace?format=";

        $sheet = $this->get("{$url}xlsx")->assertOk();
        $this->assertStringContainsString('recall-=1-2-20270310.xlsx', (string) $sheet->headers->get('Content-Disposition'));
        $file = tempnam(sys_get_temp_dir(), 'recall');
        file_put_contents($file, $sheet->streamedContent());
        $cells = IOFactory::createReader(ExcelFormat::XLSX)->load($file)->getActiveSheet()->toArray(formatData: false);
        unlink($file);
        $this->assertContains(['رقم الدفعة', '=1/2', null, null, null], $cells);
        $this->assertContains(['المستودع الرئيسي', 'مستودع', 10, 0, null], $cells);
        $this->assertContains(['العميل', 'الهاتف', 'الوكيل', 'الكمية', 'وقت التسليم'], $cells);

        $pdf = $this->get("{$url}pdf")->assertOk();
        $this->assertStringContainsString('recall-=1-2-20270310.pdf', (string) $pdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $pdf->streamedContent());
    }

    private function hold(int $quantity, mixed $at = null): void
    {
        app(StockLedger::class)->hold($at ?? $this->warehouse, $this->milk, $quantity, StockHoldKind::InTransit, StockMovementRefType::Transfer, 1);
    }

    /**
     * @return TestResponse<Response>
     */
    private function suspend(Batch $batch, string $reason = 'x'): TestResponse
    {
        return $this->postJson(self::URL."/{$batch->id}/suspend", ['reason' => $reason]);
    }
}
