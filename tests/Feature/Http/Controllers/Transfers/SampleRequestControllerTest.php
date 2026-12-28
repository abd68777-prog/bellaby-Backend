<?php

namespace Tests\Feature\Http\Controllers\Transfers;

use App\Actions\SaveTransfer;
use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Enums\SampleRequestStatus;
use App\Enums\SystemRole;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\SampleRequest;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class SampleRequestControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/sample-requests';

    private User $scientific;

    private Batch $serum;

    private Batch $flyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scientific = User::factory()->withRole(SystemRole::ScientificManager)->create();
        $this->serum = $this->sample('serum');
        $this->flyer = $this->sample('flyer');
        $this->receive($this->serum, $this->warehouse, 100);
        $this->receive($this->flyer, $this->warehouse, 100);
        $this->signIn($this->scientific);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->postJson(self::URL.'/1/reject')->assertUnauthorized();
        $this->postJson(self::URL.'/1/cancel')->assertUnauthorized();
    }

    public function test_each_side_receives_a_403_on_the_others_operations(): void
    {
        $id = $this->ask();

        $this->postJson(self::URL."/{$id}/reject", ['reason' => 'x'])->assertForbidden();
        $this->signIn($this->logistics);
        $this->postJson(self::URL)->assertForbidden();
        $this->postJson(self::URL."/{$id}/cancel")->assertForbidden();
        $this->signIn($this->agentUser);
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_a_request_is_made_with_a_201_and_the_dispatchers_are_told(): void
    {
        Notification::fake();

        $response = $this->request()->assertCreated()
            ->assertJsonPath('data.status', 'NEW')
            ->assertJsonPath('data.rep.id', $this->rep->id)
            ->assertJsonPath('data.requested_by.id', $this->scientific->id)
            ->assertJsonPath('data.lines.0.requested_quantity', 10)
            ->assertJsonPath('data.lines.0.dispatched_quantity', null)
            ->assertJsonPath('data.transfer_id', null);

        $this->assertSame(sprintf('SMP-%06d', $response->json('data.id')), $response->json('data.reference'));
        $this->assertSame(AuditAction::SampleRequestCreate, AuditLog::query()->sole()->action);
        Notification::assertSentTo($this->logistics, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::SampleRequestNew);
        Notification::assertNotSentTo($this->scientific, UserNotification::class);
    }

    public function test_bad_fields_receive_a_422(): void
    {
        $product = $this->batch('milk');
        $line = ['item_id' => $this->serum->item_id, 'quantity' => 1];

        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['rep_id', 'reason', 'lines']);
        $this->request([$line, $line], ['rep_id' => $this->scientific->id])->assertUnprocessable()
            ->assertJsonValidationErrors(['rep_id', 'lines.1.item_id']);
        $this->request([['item_id' => $product->item_id, 'quantity' => 1]])->assertUnprocessable()
            ->assertJsonPath('code', 'item_type_not_allowed_here')->assertJsonValidationErrors('lines.0.item_id');

        $this->rep->forceFill(['deactivated_at' => now()])->save();
        $this->request()->assertUnprocessable()->assertJsonValidationErrors('rep_id');
    }

    /**
     * What the request's checks passed may have changed by the time it is saved.
     */
    public function test_a_dispatch_that_fails_while_saving_changes_nothing(): void
    {
        $id = $this->ask();
        $dispatch = fn (int $quantity) => app(SaveTransfer::class)->create($this->logistics, [
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $this->bag->id,
            'sample_request_id' => $id,
            'lines' => [['item_id' => $this->serum->item_id, 'batch_id' => $this->serum->id, 'quantity' => $quantity]],
        ]);
        $failure = function (int $quantity) use ($dispatch): ApiException {
            try {
                $dispatch($quantity);
            } catch (ApiException $exception) {
                return $exception;
            }

            $this->fail('The dispatch went through.');
        };

        $this->assertSame(ErrorCode::InsufficientStock, $failure(101)->errorCode);
        $request = SampleRequest::query()->findOrFail($id);
        $this->assertSame(SampleRequestStatus::New, $request->status);
        $this->assertNull($request->lines->first()?->dispatched_quantity);
        $this->assertSame(0, Transfer::query()->count());

        $dispatch(1);
        $this->assertArrayHasKey('sample_request_id', $failure(1)->errors);
        $this->assertSame(1, Transfer::query()->count());
    }

    public function test_an_overlong_reason_or_a_bad_filter_receives_a_422(): void
    {
        $id = $this->ask();
        // The contract lists no 422 for these two operations.
        $this->withoutContractCheck();

        $this->postJson(self::URL."/{$id}/cancel", ['reason' => str_repeat('x', 1001)])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->getJson(self::URL.'?status=GONE&requested_by=someone')->assertUnprocessable()->assertJsonValidationErrors(['status', 'requested_by']);
    }

    public function test_a_dispatch_closes_the_request_even_when_it_sends_less(): void
    {
        $second = $this->batch('serum-2', item: $this->serum->item);
        $this->receive($second, $this->warehouse, 100);
        $id = $this->ask();
        Notification::fake();

        $transfer = $this->dispatchRequest($id, [[$this->serum, 4], [$second, 3]])->assertCreated()
            ->assertJsonPath('data.sample_request_id', $id)
            ->assertJsonPath('data.sample_request_reference', sprintf('SMP-%06d', $id))
            ->json('data.id');

        $this->getJson(self::URL."/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'DISPATCHED')
            ->assertJsonPath('data.lines.0.dispatched_quantity', 7)
            ->assertJsonPath('data.lines.1.dispatched_quantity', 0)
            ->assertJsonPath('data.transfer_id', $transfer)
            ->assertJsonPath('data.decided_by.id', $this->logistics->id);
        Notification::assertSentTo($this->scientific, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::SampleRequestDispatched);
    }

    public function test_a_dispatch_over_the_request_or_outside_it_receives_a_422(): void
    {
        $second = $this->batch('serum-2', item: $this->serum->item);
        $other = $this->sample('cream');
        $this->receive($second, $this->warehouse, 100);
        $this->receive($other, $this->warehouse, 100);
        $id = $this->ask();

        // Each batch fits the ten asked, the two together do not.
        $this->dispatchRequest($id, [[$this->serum, 6], [$second, 5]])->assertUnprocessable()
            ->assertJsonPath('code', 'exceeds_requested')->assertJsonValidationErrors('lines.1.quantity')->assertJsonMissingValidationErrors('lines.0.quantity');
        $this->dispatchRequest($id, [[$other, 1]])->assertUnprocessable()
            ->assertJsonPath('code', 'item_not_requested')->assertJsonValidationErrors('lines.0.item_id');

        $otherRep = User::factory()->rep()->withRole(SystemRole::Rep)->create();
        $this->dispatchRequest($id, [[$this->serum, 1]], $otherRep->stockLocation()->sole()->id)->assertUnprocessable()->assertJsonValidationErrors('to_location_id');
        $this->dispatchRequest(999, [[$this->serum, 1]])->assertUnprocessable()->assertJsonValidationErrors('sample_request_id');
        $this->assertSame('NEW', SampleRequest::query()->findOrFail($id)->status->value);
    }

    public function test_a_closed_request_receives_a_422_on_dispatch_and_a_409_on_a_decision(): void
    {
        $id = $this->ask();
        $this->dispatchRequest($id, [[$this->serum, 1]])->assertCreated();

        $this->dispatchRequest($id, [[$this->serum, 1]])->assertUnprocessable()->assertJsonValidationErrors('sample_request_id');
        $this->postJson(self::URL."/{$id}/reject", ['reason' => 'x'])->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'DISPATCHED')
            ->assertJsonPath('changed_by.id', $this->logistics->id);
        $this->signIn($this->scientific);
        $this->postJson(self::URL."/{$id}/cancel")->assertConflict();
    }

    public function test_cancelling_the_transfer_leaves_the_request_dispatched(): void
    {
        $id = $this->ask();
        $transfer = $this->dispatchRequest($id, [[$this->serum, 1]])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/transfers/{$transfer}/cancel", ['reason' => 'x'])->assertOk();

        $this->getJson(self::URL."/{$id}")->assertJsonPath('data.status', 'DISPATCHED')->assertJsonPath('data.transfer_id', $transfer);
    }

    public function test_it_is_rejected_with_a_reason_and_the_requester_is_told(): void
    {
        $id = $this->ask();
        Notification::fake();
        $this->signIn($this->logistics);

        $this->postJson(self::URL."/{$id}/reject")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(self::URL."/{$id}/reject", ['reason' => 'نفدت'])->assertOk()
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.reject_reason', 'نفدت')
            ->assertJsonPath('data.decided_by.id', $this->logistics->id);
        Notification::assertSentTo($this->scientific, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::SampleRequestRejected);
    }

    public function test_only_who_asked_cancels_it_and_others_receive_a_404(): void
    {
        $id = $this->ask();

        $this->signIn(User::factory()->withRole(SystemRole::ScientificManager)->create());
        $this->getJson(self::URL."/{$id}")->assertNotFound();
        $this->postJson(self::URL."/{$id}/cancel")->assertNotFound();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data', []);

        $this->signIn($this->scientific);
        // Without a body at all.
        $this->post(self::URL."/{$id}/cancel", headers: ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.cancel_reason', null)
            ->assertJsonPath('data.decided_by.id', $this->scientific->id);
    }

    public function test_the_list_puts_the_new_first_and_is_filtered(): void
    {
        $first = $this->ask();
        $this->travel(1)->hours();
        $second = $this->ask();
        $this->postJson(self::URL."/{$second}/cancel")->assertOk();
        $ids = fn (string $query = ''): array => $this->getJson(self::URL.$query)->assertOk()->json('data.*.id');

        $this->assertSame([$first, $second], $ids());
        $this->assertSame([$second, $first], $ids('?sort=-created_at'));
        $this->assertSame([$second], $ids('?status=CANCELLED'));
        $this->assertSame([$first, $second], $ids("?requested_by=me&rep_id={$this->rep->id}"));
        $this->assertSame([], $ids("?requested_by={$this->logistics->id}"));
        $this->assertSame([], $ids('?from=2027-03-11'));
        $this->signIn($this->logistics);
        $this->assertSame([$first, $second], $ids());
    }

    public function test_the_list_takes_no_more_queries_for_more_requests(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $this->ask();
        $count(); // The first request also loads the permissions.
        $one = $count();
        $this->ask();
        $this->ask();

        $this->assertSame($one, $count());
    }

    public function test_the_current_user_counts_the_new_requests_for_dispatchers_only(): void
    {
        $this->ask();

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.badges.sample_requests_new', null);
        $this->signIn($this->logistics);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.badges.sample_requests_new', 1);
    }

    /**
     * Ten of the serum and five of the flyer, unless other lines are given.
     *
     * @param  ?array<int, array<string, int>>  $lines
     * @param  array<string, mixed>  $fields
     * @return TestResponse<Response>
     */
    private function request(?array $lines = null, array $fields = []): TestResponse
    {
        return $this->postJson(self::URL, [
            'rep_id' => $this->rep->id,
            'reason' => 'جولة أطباء',
            'lines' => $lines ?? [['item_id' => $this->serum->item_id, 'quantity' => 10], ['item_id' => $this->flyer->item_id, 'quantity' => 5]],
            ...$fields,
        ]);
    }

    private function ask(): int
    {
        $this->signIn($this->scientific);

        return $this->request()->assertCreated()->json('data.id');
    }

    /**
     * @param  array<int, array{Batch, int}>  $lines
     * @return TestResponse<Response>
     */
    private function dispatchRequest(int $id, array $lines, ?int $to = null): TestResponse
    {
        $this->signIn($this->logistics);

        return $this->postJson('/api/v1/transfers', [
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $to ?? $this->bag->id,
            'sample_request_id' => $id,
            'lines' => array_map(fn (array $line): array => ['item_id' => $line[0]->item_id, 'batch_id' => $line[0]->id, 'quantity' => $line[1]], $lines),
        ]);
    }
}
