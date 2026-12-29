<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Actions\SaveLeave;
use App\Actions\SaveTransfer;
use App\Actions\SaveWithdrawRequest;
use App\Enums\DiscrepancySource;
use App\Enums\LeaveStatus;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Enums\TransferStatus;
use App\Enums\WithdrawStatus;
use App\Models\Batch;
use App\Models\Leave;
use App\Models\RejectedReceipt;
use App\Models\StockDiscrepancy;
use App\Models\User;
use App\Models\WithdrawRequest;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\Notification;

/**
 * Records that act on something that waits on the server: transfers, withdraw
 * requests and leaves.
 */
class SyncPushDocumentsTest extends SyncPushTestCase
{
    public function test_a_receipt_brings_the_goods_into_the_bag_at_the_time_of_the_phone(): void
    {
        $serum = $this->sample('serum');
        $transfer = $this->transfer($serum, 6);
        $receipt = ['client_uuid' => $this->uuid(), 'transfer_id' => $transfer->id, 'received_at' => '2027-03-10T07:00:00Z'];

        $this->assertSame(['UPDATED', $transfer->id], array_values(array_intersect_key($this->pushOne('transfer_receipts', $receipt), ['status' => 1, 'id' => 1])));
        $again = $this->pushOne('transfer_receipts', $receipt);

        $this->assertSame(['DUPLICATE', 'transfer_already_received'], [$again['status'], $again['error']['code']]);
        $this->assertSame(6, $this->inBag($serum));
        $this->assertSame([TransferStatus::Received, $this->rep->id], [$transfer->refresh()->status, $transfer->received_by]);
        $this->assertSame('2027-03-10 07:00:00', $transfer->received_at?->toDateTimeString());
    }

    public function test_a_receipt_of_a_cancelled_transfer_is_refused_and_kept_for_the_warehouse(): void
    {
        $serum = $this->sample('serum');
        $transfer = $this->transfer($serum, 6);
        app(SaveTransfer::class)->cancel($this->logistics, $transfer, 'خطأ');
        $receipt = ['client_uuid' => $this->uuid(), 'transfer_id' => $transfer->id, 'received_at' => '2027-03-10T07:00:00Z'];
        Notification::fake();

        $first = $this->pushOne('transfer_receipts', $receipt);
        $this->pushOne('transfer_receipts', $receipt);

        $this->assertSame(['REJECTED', 'transfer_cancelled'], [$first['status'], $first['error']['code']]);
        $this->assertSame(0, $this->inBag($serum));
        $this->assertSame(1, RejectedReceipt::query()->count());
        Notification::assertSentToTimes($this->logistics, UserNotification::class, 1);
        $this->signIn($this->logistics);
        $this->getJson("/api/v1/transfers/{$transfer->id}")->assertOk()
            ->assertJsonPath('data.rejected_receipts.0.by.id', $this->rep->id)
            ->assertJsonPath('data.rejected_receipts.0.attempted_at', '2027-03-10T07:00:00Z');
    }

    public function test_a_transfer_to_someone_else_is_not_received(): void
    {
        $batch = $this->batch('tablets');
        $this->receive($batch, $this->warehouse, 5);
        $transfer = app(SaveTransfer::class)->create($this->logistics, [
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $this->store->id,
            'lines' => [['item_id' => $batch->item_id, 'batch_id' => $batch->id, 'quantity' => 5]],
        ]);

        $result = $this->pushOne('transfer_receipts', ['client_uuid' => $this->uuid(), 'transfer_id' => $transfer->id, 'received_at' => '2027-03-10T07:00:00Z']);

        $this->assertSame(['REJECTED', 'validation_failed'], [$result['status'], $result['error']['code']]);
        $this->assertSame(TransferStatus::InTransit, $transfer->refresh()->status);
    }

    public function test_a_handover_without_lines_hands_everything_over(): void
    {
        $serum = $this->sample('serum');
        $this->receive($serum, $this->bag, 10);
        $request = $this->withdraw($serum, 4);

        $result = $this->pushOne('withdraw_handovers', $this->handover($request));

        $this->assertSame(['UPDATED', []], [$result['status'], $result['flags']]);
        $this->assertSame(6, $this->inBag($serum));
        $request->refresh();
        $this->assertSame([WithdrawStatus::HandedOver, $this->rep->id, false, 4], [$request->status, $request->confirmed_by, $request->confirmed_on_behalf, $request->lines->sole()->actual_quantity]);
        $this->assertSame('DUPLICATE', $this->pushOne('withdraw_handovers', $this->handover($request))['status']);
        $this->assertSame(6, $this->inBag($serum));
    }

    public function test_less_than_asked_is_recorded_as_a_difference(): void
    {
        $serum = $this->sample('serum');
        $this->receive($serum, $this->bag, 10);
        $request = $this->withdraw($serum, 4);

        $result = $this->pushOne('withdraw_handovers', $this->handover($request, 3));

        $this->assertSame(['STOCK_DISCREPANCY'], $result['flags']);
        $this->assertSame(7, $this->inBag($serum));
        $discrepancy = StockDiscrepancy::query()->sole();
        $this->assertSame([DiscrepancySource::WithdrawHandover, 4, 3], [$discrepancy->source, $discrepancy->expected, $discrepancy->actual]);
        $this->assertNotNull($discrepancy->flag_id);
    }

    public function test_more_than_asked_or_a_cancelled_request_is_refused(): void
    {
        $serum = $this->sample('serum');
        $this->receive($serum, $this->bag, 10);
        $request = $this->withdraw($serum, 4);
        $cancelled = $this->withdraw($serum, 1);
        app(SaveWithdrawRequest::class)->cancel($this->logistics, $cancelled, 'لم يعد مطلوبًا');

        $results = $this->pushed(['withdraw_handovers' => [$this->handover($request, 5), $this->handover($cancelled)]]);

        $this->assertSame(['withdraw_quantity_exceeds', 'withdraw_cancelled'], array_column(array_column($results, 'error'), 'code'));
        $this->assertSame(10, $this->inBag($serum));
    }

    public function test_a_leave_is_asked_for_and_taken_back_in_one_push(): void
    {
        User::factory()->withRole(SystemRole::Executive)->create();
        $leave = ['client_uuid' => $this->uuid(), 'from' => '2027-03-15', 'to' => '2027-03-16'];
        $cancellation = ['client_uuid' => $this->uuid(), 'leave_client_uuid' => $leave['client_uuid']];

        $results = $this->pushed(['leave_cancellations' => [$cancellation], 'leave_requests' => [$leave]]);

        $this->assertSame(['CREATED', 'UPDATED'], array_column($results, 'status'));
        $this->assertSame(LeaveStatus::Cancelled, Leave::query()->sole()->status);
        $this->assertSame(['DUPLICATE', 'DUPLICATE'], array_column($this->pushed(['leave_requests' => [$leave], 'leave_cancellations' => [$cancellation]]), 'status'));
    }

    public function test_a_leave_goes_to_the_manager_who_is_told(): void
    {
        $manager = User::factory()->withRole(SystemRole::Supervisor)->create();
        $this->rep->forceFill(['manager_id' => $manager->id])->save();
        Notification::fake();

        $this->pushOne('leave_requests', ['client_uuid' => $this->uuid(), 'from' => '2027-03-15', 'to' => '2027-03-16']);

        $this->assertSame($manager->id, Leave::query()->sole()->approver_id);
        Notification::assertSentTo($manager, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::LeaveRequested);
    }

    public function test_a_leave_the_rules_refuse_says_why(): void
    {
        User::factory()->withRole(SystemRole::Executive)->create();
        Leave::factory()->create(['user_id' => $this->rep->id, 'from_date' => '2027-03-20', 'to_date' => '2027-03-21']);
        $ask = fn (string $from, string $to): array => ['client_uuid' => $this->uuid(), 'from' => $from, 'to' => $to];

        $results = $this->pushed(['leave_requests' => [$ask('2027-02-27', '2027-02-28'), $ask('2027-03-21', '2027-03-22'), $ask('2027-03-02', '2027-03-02')]]);

        $this->assertSame(['leave_before_current_month', 'validation_failed', 'validation_failed'], array_column(array_column($results, 'error'), 'code'));
        $this->assertSame(1, Leave::query()->count());
    }

    public function test_a_leave_that_began_or_belongs_to_another_is_not_cancelled(): void
    {
        $executive = User::factory()->withRole(SystemRole::Executive)->create();
        $begun = app(SaveLeave::class)->create($this->rep, ['from' => '2027-03-09', 'to' => '2027-03-11', 'reason' => 'مرض']);
        app(SaveLeave::class)->decide($executive, $begun, ['decision' => 'APPROVED']);
        $theirs = Leave::factory()->create(['from_date' => '2027-04-01', 'to_date' => '2027-04-02']);

        $results = $this->pushed(['leave_cancellations' => [
            ['client_uuid' => $this->uuid(), 'leave_id' => $begun->id],
            ['client_uuid' => $this->uuid(), 'leave_id' => $theirs->id],
        ]]);

        $this->assertSame(['leave_already_decided', 'validation_failed'], array_column(array_column($results, 'error'), 'code'));
        $this->assertSame(LeaveStatus::Pending, $theirs->refresh()->status);
    }

    private function withdraw(Batch $batch, int $quantity): WithdrawRequest
    {
        return app(SaveWithdrawRequest::class)->create($this->logistics, [
            'rep_id' => $this->rep->id,
            'to_location_id' => $this->warehouse->id,
            'reason' => 'نهاية الحملة',
            'lines' => [['item_id' => $batch->item_id, 'batch_id' => $batch->id, 'quantity' => $quantity]],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function handover(WithdrawRequest $request, ?int $actual = null): array
    {
        return [
            'client_uuid' => $this->uuid(),
            'withdraw_request_id' => $request->id,
            'handed_at' => '2027-03-10T08:00:00Z',
            ...($actual === null ? [] : ['lines' => [['line_id' => $request->lines()->value('id'), 'actual_quantity' => $actual]]]),
        ];
    }
}
