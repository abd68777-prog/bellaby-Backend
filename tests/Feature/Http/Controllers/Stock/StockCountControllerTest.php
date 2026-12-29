<?php

namespace Tests\Feature\Http\Controllers\Stock;

use App\Actions\StockLedger;
use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\DiscrepancySource;
use App\Enums\NotificationType;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Delegation;
use App\Models\DeviceChangeRequest;
use App\Models\Flag;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockDiscrepancy;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

class StockCountControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/stock-counts';

    private User $worker;

    private User $executive;

    private Batch $serum;

    private Batch $cream;

    protected function setUp(): void
    {
        parent::setUp();

        $this->worker = User::factory()->withRole(SystemRole::WarehouseWorker)->create(['name' => 'ماهر']);
        $this->executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->serum = $this->batch('serum');
        $this->cream = $this->batch('cream');
        $this->receive($this->serum, $this->warehouse, 100, '2027-03-09 08:00:00');
        $this->receive($this->cream, $this->warehouse, 50, '2027-03-09 08:00:00');
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();

        foreach (['lines', 'submit', 'approve', 'return', 'cancel'] as $action) {
            $this->postJson(self::URL."/1/{$action}")->assertUnauthorized();
        }
    }

    public function test_each_action_receives_a_403_without_its_permission(): void
    {
        $this->signIn($this->worker);

        $this->postJson(self::URL)->assertForbidden();

        foreach (['approve', 'return', 'cancel'] as $action) {
            $this->postJson(self::URL."/1/{$action}")->assertForbidden();
        }

        $this->signIn($this->executive);

        $this->postJson(self::URL)->assertForbidden();
        $this->postJson(self::URL.'/1/lines')->assertForbidden();
        $this->postJson(self::URL.'/1/submit')->assertForbidden();
    }

    public function test_a_count_is_created_with_a_201_and_its_worker_is_told(): void
    {
        Notification::fake();

        $this->postJson(self::URL, ['location_id' => $this->warehouse->id, 'assigned_to' => $this->worker->id, 'note' => 'الرف الأول'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'IN_PROGRESS')
            ->assertJsonPath('data.location.id', $this->warehouse->id)
            ->assertJsonPath('data.assigned_to.id', $this->worker->id)
            ->assertJsonPath('data.created_by.id', $this->logistics->id)
            ->assertJsonPath('data.lines', [])
            ->assertJsonPath('data.lines_count', 0)
            ->assertJsonPath('data.adjustments_count', null);

        $this->assertSame(AuditAction::StockCountCreate, AuditLog::query()->sole()->action);
        Notification::assertSentTo($this->worker, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::StockCountAssigned);
    }

    public function test_a_second_open_count_of_a_place_receives_a_409(): void
    {
        $this->open();

        $this->postJson(self::URL, ['location_id' => $this->warehouse->id])->assertConflict()->assertJsonPath('code', 'count_in_progress');
        $this->assertSame(1, StockCount::query()->count());
    }

    public function test_only_an_active_warehouse_and_warehouse_worker_are_accepted_with_a_422(): void
    {
        $this->postJson(self::URL, ['location_id' => $this->store->id, 'assigned_to' => $this->logistics->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['location_id', 'assigned_to']);
    }

    public function test_a_line_is_saved_with_a_201_against_the_balance_of_that_moment(): void
    {
        $count = $this->open();
        app(StockLedger::class)->hold($this->warehouse, $this->serum, 10, StockHoldKind::InTransit, StockMovementRefType::Transfer, 99);

        $this->line($count, $this->serum, 88)->assertCreated()
            ->assertJsonPath('data.expected_qty', 90)
            ->assertJsonPath('data.actual_qty', 88)
            ->assertJsonPath('data.difference', -2)
            ->assertJsonPath('data.counted_by.id', $this->logistics->id)
            ->assertJsonPath('data.superseded', false);
    }

    public function test_counting_a_batch_again_replaces_its_line(): void
    {
        $count = $this->open();

        $this->line($count, $this->serum, 88)->assertCreated();
        $this->line($count, $this->serum, 100)->assertCreated()->assertJsonPath('data.difference', 0);

        $this->assertSame(1, $count->lines()->count());
    }

    public function test_a_suspended_batch_and_one_that_is_not_there_are_counted(): void
    {
        $count = $this->open();
        $this->serum->forceFill(['status' => BatchStatus::Suspended])->save();
        $elsewhere = $this->batch('gel');

        $this->line($count, $this->serum, 100)->assertCreated();
        $this->line($count, $elsewhere, 3)->assertCreated()->assertJsonPath('data.expected_qty', 0);
    }

    public function test_a_batch_of_another_item_or_a_negative_quantity_receives_a_422(): void
    {
        $count = $this->open();

        $this->postJson(self::URL."/{$count->id}/lines", ['item_id' => $this->cream->item_id, 'batch_id' => $this->serum->id, 'actual_qty' => -1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['actual_qty']);
        $this->postJson(self::URL."/{$count->id}/lines", ['item_id' => $this->cream->item_id, 'batch_id' => $this->serum->id, 'actual_qty' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['batch_id']);
    }

    public function test_a_worker_reaches_only_the_counts_assigned_to_them_else_404(): void
    {
        $theirs = $this->open(['assigned_to' => $this->worker->id]);
        $other = $this->open(['location_id' => Location::factory()->create()->id]);
        $this->signIn($this->worker);

        $this->withoutContractFields('data.*.lines')->getJson(self::URL)->assertOk()->assertJsonPath('data.*.id', [$theirs->id]);
        $this->getJson(self::URL."/{$other->id}")->assertNotFound();
        $this->line($other, $this->serum, 1)->assertNotFound();
        $this->postJson(self::URL."/{$other->id}/submit")->assertNotFound();
        $this->line($theirs, $this->serum, 100)->assertCreated();
        $this->postJson(self::URL."/{$theirs->id}/submit")->assertOk()->assertJsonPath('data.status', 'SUBMITTED');
    }

    public function test_submitting_without_lines_receives_a_422(): void
    {
        $count = $this->open();

        // The contract describes the code, but lists no 422 for the operation.
        $this->postJson(self::URL."/{$count->id}/submit")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'count_has_no_lines');
    }

    public function test_a_submitted_count_locks_its_lines_with_a_409_and_tells_the_approvers(): void
    {
        $count = $this->open();
        $this->line($count, $this->serum, 90);
        Notification::fake();

        $this->postJson(self::URL."/{$count->id}/submit")->assertOk()->assertJsonPath('data.submitted_by.id', $this->logistics->id);

        $this->line($count, $this->serum, 95)->assertConflict()->assertJsonPath('code', 'lines_locked');
        $this->postJson(self::URL."/{$count->id}/submit")->assertConflict()->assertJsonPath('code', 'invalid_status');
        Notification::assertSentTo($this->executive, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::StockCountSubmitted);
    }

    public function test_approving_moves_the_differences_and_records_them_with_a_200(): void
    {
        $count = $this->submitted([[$this->serum, 90], [$this->cream, 55]]);
        $this->signIn($this->executive);

        $response = $this->postJson(self::URL."/{$count->id}/approve")->assertOk()
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.approved_by.id', $this->executive->id)
            ->assertJsonPath('data.on_behalf_of', null)
            ->assertJsonPath('data.adjustments_count', 2)
            ->assertJsonPath('data.differences_count', 2);

        $this->assertSame([90, 55], [$this->onHand($this->serum), $this->onHand($this->cream)]);
        $this->assertSame(2, StockMovement::query()->where('kind', StockMovementKind::CountAdjustment)->count());
        $this->assertSame(StockDiscrepancy::query()->orderBy('id')->pluck('id')->all(), $response->json('data.discrepancy_ids'));
        $this->assertSame([100, 90, DiscrepancySource::StockCount], array_values(StockDiscrepancy::query()->where('batch_id', $this->serum->id)->sole()->only(['expected', 'actual', 'source'])));
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::StockCountApprove)->count());
    }

    public function test_a_difference_is_flagged_on_who_counted_else_on_who_opened_the_count(): void
    {
        $assigned = $this->submitted([[$this->serum, 90]], ['assigned_to' => $this->worker->id]);
        $this->signIn($this->executive);
        $this->postJson(self::URL."/{$assigned->id}/approve")->assertOk();
        $this->signIn($this->logistics);
        $open = $this->submitted([[$this->serum, 95]]);
        $this->signIn($this->executive);
        $this->postJson(self::URL."/{$open->id}/approve")->assertOk();

        [$first, $second] = Flag::query()->orderBy('id')->get()->all();
        $this->assertSame([$this->worker->id, $this->logistics->id], [$first->subject_user_id, $second->subject_user_id]);
        $this->assertSame(['COUNT', $assigned->id, -10], [$first->details['source'], $first->details['count_id'], $first->details['difference']]);
        // More than the books say is a difference too.
        $this->assertSame(5, $second->details['difference']);
        $this->assertSame([$first->id, $second->id], StockDiscrepancy::query()->orderBy('id')->pluck('flag_id')->all());
    }

    public function test_only_the_difference_moves_when_stock_left_after_the_count(): void
    {
        $count = $this->submitted([[$this->serum, 97]]);
        // In the same second as the count: not a late movement.
        $this->move($this->serum, $this->warehouse, $this->store, 40);
        $this->signIn($this->executive);

        $this->postJson(self::URL."/{$count->id}/approve")->assertOk()
            ->assertJsonPath('data.lines.0.expected_qty', 100)
            ->assertJsonPath('data.lines.0.expected_recalculated', false);

        $this->assertSame(57, $this->onHand($this->serum));
    }

    public function test_a_late_movement_dated_before_the_count_recalculates_what_was_expected(): void
    {
        $count = $this->submitted([[$this->serum, 70]]);
        $this->travel(1)->hours();
        $this->move($this->serum, $this->warehouse, $this->store, 30, at: '2027-03-10 08:00:00');
        $this->signIn($this->executive);

        $this->postJson(self::URL."/{$count->id}/approve")->assertOk()
            ->assertJsonPath('data.lines.0.expected_qty', 70)
            ->assertJsonPath('data.lines.0.difference', 0)
            ->assertJsonPath('data.lines.0.expected_recalculated', true)
            ->assertJsonPath('data.adjustments_count', 0);

        $this->assertSame(70, $this->onHand($this->serum));
        $this->assertSame(0, StockDiscrepancy::query()->count());
    }

    public function test_a_late_receipt_of_units_that_had_left_changes_nothing(): void
    {
        $this->travelTo('2027-03-10 08:00:00');
        app(StockLedger::class)->hold($this->warehouse, $this->serum, 10, StockHoldKind::InTransit, StockMovementRefType::Transfer, 99);
        $this->travelTo('2027-03-10 09:00:00');
        $count = $this->submitted([[$this->serum, 90]]);
        $this->travel(1)->hours();
        app(StockLedger::class)->move($this->serum, $this->warehouse, $this->store, 10, StockMovementKind::Transfer, StockMovementRefType::Transfer, 99, $this->logistics, CarbonImmutable::parse('2027-03-10 08:30:00'), consumesHold: true);
        $this->signIn($this->executive);

        $this->postJson(self::URL."/{$count->id}/approve")->assertOk()
            ->assertJsonPath('data.lines.0.expected_qty', 90)
            ->assertJsonPath('data.lines.0.expected_recalculated', false)
            ->assertJsonPath('data.adjustments_count', 0);
    }

    public function test_a_shortage_larger_than_what_is_left_is_refused_and_nothing_changes(): void
    {
        $count = $this->submitted([[$this->cream, 60], [$this->serum, 0]]);
        $this->move($this->serum, $this->warehouse, $this->store, 40);
        $this->signIn($this->executive);

        $this->postJson(self::URL."/{$count->id}/approve")->assertUnprocessable()->assertJsonPath('code', 'insufficient_stock');

        $this->assertSame([60, 50], [$this->onHand($this->serum), $this->onHand($this->cream)]);
        $this->assertSame('SUBMITTED', $count->refresh()->status->value);
    }

    public function test_a_returned_count_is_counted_again_and_only_the_new_lines_apply(): void
    {
        $count = $this->submitted([[$this->serum, 10], [$this->cream, 10]], ['assigned_to' => $this->worker->id]);
        $this->signIn($this->executive);
        Notification::fake();

        $this->postJson(self::URL."/{$count->id}/return", ['reason' => 'أعد العدّ'])->assertOk()
            ->assertJsonPath('data.status', 'IN_PROGRESS')
            ->assertJsonPath('data.submitted_at', null)
            ->assertJsonPath('data.return_history.0.reason', 'أعد العدّ')
            ->assertJsonPath('data.lines.*.superseded', [true, true])
            ->assertJsonPath('data.lines_count', 0);
        Notification::assertSentTo($this->worker, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::StockCountReturned);

        $this->postJson(self::URL."/{$count->id}/approve")->assertConflict()
            ->assertJsonPath('code', 'already_decided')
            ->assertJsonPath('decided_by.id', $this->executive->id)
            ->assertJsonPath('reason', 'أعد العدّ');

        $this->signIn($this->worker);
        $this->postJson(self::URL."/{$count->id}/submit")->assertJsonPath('code', 'count_has_no_lines');
        $this->line($count, $this->serum, 99)->assertCreated();
        $this->postJson(self::URL."/{$count->id}/submit")->assertOk();
        $this->signIn($this->executive);
        $this->postJson(self::URL."/{$count->id}/approve")->assertOk()->assertJsonPath('data.adjustments_count', 1);

        $this->assertSame([99, 50], [$this->onHand($this->serum), $this->onHand($this->cream)]);
        $this->assertSame(3, $count->lines()->count());
    }

    public function test_returning_without_a_reason_receives_a_422(): void
    {
        $count = $this->submitted([[$this->serum, 90]]);
        $this->signIn($this->executive);

        $this->postJson(self::URL."/{$count->id}/return")->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }

    public function test_deciding_again_receives_a_409_with_the_first_decision(): void
    {
        $count = $this->submitted([[$this->serum, 90]]);
        $this->signIn($this->executive);
        $this->postJson(self::URL."/{$count->id}/approve")->assertOk();

        $this->postJson(self::URL."/{$count->id}/return", ['reason' => 'x'])->assertConflict()
            ->assertJsonPath('code', 'already_decided')
            ->assertJsonPath('current_status', 'APPROVED')
            ->assertJsonPath('decided_by.id', $this->executive->id);
    }

    public function test_approving_a_count_that_was_never_sent_receives_a_409(): void
    {
        $count = $this->open();
        $this->signIn($this->executive);

        $this->postJson(self::URL."/{$count->id}/approve")->assertConflict()->assertJsonPath('code', 'invalid_status');
    }

    public function test_a_delegate_decides_for_the_executive_but_not_on_their_own_count(): void
    {
        $own = $this->submitted([[$this->serum, 90]]);
        $other = $this->submitted([[$this->cream, 40]], ['location_id' => ($place = Location::factory()->create())->id]);
        StockCount::query()->whereKey($other->id)->update(['created_by' => $this->executive->id]);
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $this->logistics->id, 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-12']);

        $this->getJson('/api/v1/me/pending-decisions?kind=STOCK_COUNT')->assertOk()->assertJsonPath('data.*.ref_id', [$other->id]);
        $this->postJson(self::URL."/{$own->id}/approve")->assertForbidden()->assertJsonPath('code', 'self_decision_forbidden');
        $this->postJson(self::URL."/{$other->id}/approve")->assertOk()->assertJsonPath('data.on_behalf_of.id', $this->executive->id);
        $this->assertSame($this->executive->id, AuditLog::query()->where('action', AuditAction::StockCountApprove)->sole()->on_behalf_of_id);
    }

    public function test_a_submitted_count_waits_in_the_executives_decisions(): void
    {
        $count = $this->submitted([[$this->serum, 90]]);
        $this->signIn($this->executive);

        $this->getJson('/api/v1/me/pending-decisions')->assertOk()
            ->assertJsonPath('data.0.kind', 'STOCK_COUNT')
            ->assertJsonPath('data.0.ref_id', $count->id)
            ->assertJsonPath('data.0.screen', 'W16')
            ->assertJsonPath('data.0.delegable', true)
            ->assertJsonPath('data.0.meta.differences_count', 1);
    }

    public function test_a_delegate_with_decisions_of_their_own_sees_both_kinds(): void
    {
        $count = $this->submitted([[$this->serum, 90]]);
        StockCount::query()->whereKey($count->id)->update(['created_by' => $this->executive->id]);
        DeviceChangeRequest::factory()->create();
        $it = User::factory()->withRole(SystemRole::It)->create();
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $it->id, 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-12']);
        $this->signIn($it);

        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.badges.pending_decisions', 2);
    }

    public function test_a_delegate_is_not_told_of_a_count_they_may_not_decide_on(): void
    {
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $this->logistics->id, 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-12']);
        Notification::fake();

        $this->submitted([[$this->serum, 90]]);

        Notification::assertSentTo($this->executive, UserNotification::class);
        Notification::assertNotSentTo($this->logistics, UserNotification::class);
    }

    public function test_an_open_count_is_cancelled_with_a_200_and_a_decided_one_receives_a_409(): void
    {
        $count = $this->submitted([[$this->serum, 90]]);

        $this->postJson(self::URL."/{$count->id}/cancel", ['reason' => 'خطأ'])->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.cancelled_by.id', $this->logistics->id);
        $this->postJson(self::URL."/{$count->id}/cancel", ['reason' => 'خطأ'])->assertConflict()->assertJsonPath('code', 'invalid_status');
        $this->assertSame(100, $this->onHand($this->serum));
        $this->assertSame('IN_PROGRESS', $this->open()->status->value);
    }

    public function test_a_count_is_shown_with_its_lines_and_a_200(): void
    {
        $count = $this->submitted([[$this->serum, 90], [$this->cream, 50]]);
        $this->signIn($this->executive);

        $this->getJson(self::URL."/{$count->id}")->assertOk()
            ->assertJsonPath('data.lines.*.batch.id', [$this->serum->id, $this->cream->id])
            ->assertJsonPath('data.lines.*.difference', [-10, 0])
            ->assertJsonPath('data.lines_count', 2)
            ->assertJsonPath('data.differences_count', 1);
    }

    public function test_a_missing_count_receives_a_404(): void
    {
        $this->getJson(self::URL.'/999')->assertNotFound();
        $this->postJson(self::URL.'/999/cancel', ['reason' => 'x'])->assertNotFound();
    }

    public function test_the_list_is_filtered_and_has_counts_but_no_lines_without_a_query_per_count(): void
    {
        $first = $this->submitted([[$this->serum, 90]]);
        $this->travel(1)->minutes();
        $second = $this->submitted([[$this->cream, 50]], ['location_id' => Location::factory()->create()->id]);
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->withoutContractFields('data.*.lines')->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $withTwo = $queries();
        $this->open(['location_id' => Location::factory()->create()->id]);

        $this->assertSame($withTwo, $queries());
        $this->getJson(self::URL.'?status=SUBMITTED&location_id='.$first->location_id)->assertOk()
            ->assertJsonPath('data.*.id', [$first->id])
            ->assertJsonPath('data.0.lines_count', 1)
            ->assertJsonPath('data.0.differences_count', 1)
            ->assertJsonMissingPath('data.0.lines');
        $this->getJson(self::URL.'?status=SUBMITTED')->assertJsonPath('data.*.id', [$second->id, $first->id]);
    }

    public function test_an_assigned_open_count_shows_before_the_worker_is_deactivated(): void
    {
        $count = $this->open(['assigned_to' => $this->worker->id]);
        $this->signIn(User::factory()->withRole(SystemRole::It)->create());

        $this->getJson("/api/v1/users/{$this->worker->id}/deactivation-preview")->assertOk()
            ->assertJsonPath('data.pending_documents', [['type' => 'stock_count', 'id' => $count->id, 'status' => 'IN_PROGRESS']]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function open(array $data = []): StockCount
    {
        $id = $this->postJson(self::URL, ['location_id' => $this->warehouse->id, ...$data])->assertCreated()->json('data.id');

        return StockCount::query()->findOrFail($id);
    }

    /**
     * A count with lines, sent for approval by the logistics user.
     *
     * @param  list<array{Batch, int}>  $lines
     * @param  array<string, mixed>  $data
     */
    private function submitted(array $lines, array $data = []): StockCount
    {
        $count = $this->open($data);

        foreach ($lines as [$batch, $actual]) {
            $this->line($count, $batch, $actual)->assertCreated();
        }

        $this->postJson(self::URL."/{$count->id}/submit")->assertOk();

        return $count;
    }

    /**
     * @return TestResponse<Response>
     */
    private function line(StockCount $count, Batch $batch, int $actual): TestResponse
    {
        return $this->postJson(self::URL."/{$count->id}/lines", ['item_id' => $batch->item_id, 'batch_id' => $batch->id, 'actual_qty' => $actual]);
    }

    private function onHand(Batch $batch): int
    {
        return (int) StockBalance::query()->where(['location_id' => $this->warehouse->id, 'batch_id' => $batch->id])->value('on_hand');
    }
}
