<?php

namespace Tests\Feature\Http\Controllers\Transfers;

use App\Actions\SetUserActivation;
use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\DiscrepancySource;
use App\Enums\FlagType;
use App\Enums\NotificationType;
use App\Enums\StockMovementKind;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Flag;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockDiscrepancy;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class WithdrawRequestControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/withdraw-requests';

    private Batch $serum;

    private Batch $flyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->serum = $this->sample('serum');
        $this->flyer = $this->sample('flyer');
        $this->receive($this->serum, $this->bag, 30);
        $this->receive($this->flyer, $this->bag, 20);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->postJson(self::URL.'/1/cancel')->assertUnauthorized();
        $this->postJson(self::URL.'/1/confirm-on-behalf')->assertUnauthorized();
    }

    public function test_users_without_the_permissions_receive_a_403(): void
    {
        $this->signIn(User::factory()->withRole(SystemRole::SalesManager)->create());

        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL)->assertForbidden();
        $this->postJson(self::URL.'/1/cancel')->assertForbidden();
        $this->postJson(self::URL.'/1/confirm-on-behalf')->assertForbidden();
    }

    public function test_a_request_is_made_with_a_201_without_touching_the_balance(): void
    {
        Notification::fake();
        $this->serum->forceFill(['status' => BatchStatus::Suspended])->save();

        $response = $this->request()->assertCreated()
            ->assertJsonPath('data.status', 'REQUESTED')
            ->assertJsonPath('data.rep.id', $this->rep->id)
            ->assertJsonPath('data.to_location.id', $this->warehouse->id)
            ->assertJsonPath('data.lines.0.requested_quantity', 10)
            ->assertJsonPath('data.lines.0.actual_quantity', null)
            ->assertJsonPath('data.confirmed_on_behalf', false)
            ->assertJsonPath('data.rep_active', true);

        $this->assertSame(sprintf('WDR-%06d', $response->json('data.id')), $response->json('data.reference'));
        $this->assertSame(30, $this->onHand($this->bag, $this->serum));
        $this->assertSame(AuditAction::WithdrawRequestCreate, AuditLog::query()->sole()->action);
        Notification::assertSentTo($this->rep, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::WithdrawRequested);
    }

    public function test_a_closed_accounts_stock_is_asked_back_and_it_is_not_told(): void
    {
        $expired = $this->sample('old', '2027-01-01');
        $this->receive($expired, $this->bag, 5);
        $this->closeAccount();
        Notification::fake();

        $this->request([[$expired, 5]])->assertCreated()->assertJsonPath('data.rep_active', false);

        Notification::assertNothingSent();
    }

    public function test_bad_fields_or_more_than_the_balance_receive_a_422(): void
    {
        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['rep_id', 'to_location_id', 'reason', 'lines']);
        $this->request([[$this->serum, 1], [$this->serum, 1]], ['rep_id' => $this->logistics->id, 'to_location_id' => $this->store->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['rep_id', 'to_location_id', 'lines.1.batch_id']);
        $this->request([[$this->serum, 31]])->assertUnprocessable()
            ->assertJsonPath('code', 'insufficient_stock')->assertJsonValidationErrors('lines.0.quantity');

        // A representative may owe stock; nothing of that is there to take.
        $this->move($this->serum, $this->bag, null, 40, StockMovementKind::VisitDistribution);
        $this->request([[$this->serum, 1]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
    }

    public function test_it_is_cancelled_with_a_reason_and_only_once(): void
    {
        $id = $this->ask();
        Notification::fake();

        $this->postJson(self::URL."/{$id}/cancel")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(self::URL."/{$id}/cancel", ['reason' => 'خطأ'])->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.cancel_reason', 'خطأ')
            ->assertJsonPath('data.cancelled_by.id', $this->logistics->id);
        $this->postJson(self::URL."/{$id}/cancel", ['reason' => 'x'])->assertConflict()->assertJsonPath('code', 'invalid_status');
        $this->postJson(self::URL.'/999/cancel', ['reason' => 'x'])->assertNotFound();
        Notification::assertSentTo($this->rep, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::WithdrawCancelled);
    }

    public function test_a_representative_sees_their_own_and_another_receives_a_404(): void
    {
        $id = $this->ask();
        // Made now: after a representative signs in, roles resolve for their guard.
        $other = User::factory()->rep()->withRole(SystemRole::Rep)->create();

        $this->signIn($this->rep);
        $this->getJson(self::URL."/{$id}")->assertOk()->assertJsonPath('data.id', $id);
        $this->signIn($other);
        $this->getJson(self::URL."/{$id}")->assertNotFound();
    }

    public function test_a_confirmation_moves_what_came_back_and_records_the_differences(): void
    {
        $id = $this->ask([[$this->serum, 30], [$this->flyer, 20]]);
        $this->closeAccount();

        $response = $this->confirm($id, [[$this->serum, 28], [$this->flyer, 0]])->assertOk()
            ->assertJsonPath('data.status', 'HANDED_OVER')
            ->assertJsonPath('data.confirmed_on_behalf', true)
            ->assertJsonPath('data.confirmed_by.id', $this->logistics->id)
            ->assertJsonPath('data.lines.*.actual_quantity', [28, 0])
            ->assertJsonPath('discrepancies.*.rep_balance', [30, 20])
            ->assertJsonPath('discrepancies.*.difference', [-2, -20]);

        $this->assertSame([2, 28, 20], [$this->onHand($this->bag, $this->serum), $this->onHand($this->warehouse, $this->serum), $this->onHand($this->bag, $this->flyer)]);
        $this->assertSame(1, StockMovement::query()->where('kind', StockMovementKind::Withdraw)->count());
        $saved = StockDiscrepancy::query()->orderBy('id')->get();
        $this->assertSame([DiscrepancySource::WithdrawOnBehalf, 30, 28, $id], [$saved[0]->source, $saved[0]->expected, $saved[0]->actual, $saved[0]->ref_id]);
        $this->assertCount(2, $saved);
        $flags = Flag::query()->orderBy('id')->get();
        $this->assertSame($flags->modelKeys(), $response->json('discrepancies.*.flag_id'));
        $this->assertSame([$this->rep->id, FlagType::StockDiscrepancy, $saved[0]->id], [$flags[0]->subject_user_id, $flags[0]->type, $flags[0]->ref_id]);
        $this->assertSame(['WITHDRAW', $id, -2], [$flags[0]->details['source'], $flags[0]->details['withdraw_request_id'], $flags[0]->details['difference']]);
    }

    public function test_a_balance_that_fell_meanwhile_goes_below_zero(): void
    {
        $id = $this->ask([[$this->serum, 30]]);
        $this->move($this->serum, $this->bag, null, 25, StockMovementKind::VisitDistribution);
        $this->closeAccount();

        $this->confirm($id, [[$this->serum, 30]])->assertOk()
            ->assertJsonPath('discrepancies.0.rep_balance', 5)
            ->assertJsonPath('discrepancies.0.difference', 25);

        $this->assertSame(-25, $this->onHand($this->bag, $this->serum));
    }

    public function test_bad_lines_receive_a_422(): void
    {
        $id = $this->ask();
        $this->closeAccount();

        $this->confirm($id, [[$this->serum, 11], [$this->flyer, 5]])->assertUnprocessable()
            ->assertJsonPath('code', 'exceeds_requested')->assertJsonValidationErrors('lines.0.actual_quantity');
        $this->confirm($id, [[$this->serum, 1]])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->confirm($id, [[$this->serum, 1], [$this->sample('cream'), 1]])->assertUnprocessable()->assertJsonValidationErrors('lines.1.batch_id');
        $this->assertSame(30, $this->onHand($this->bag, $this->serum));
    }

    public function test_an_open_account_or_a_closed_request_receives_a_409(): void
    {
        $id = $this->ask();
        $all = [[$this->serum, 10], [$this->flyer, 5]];

        $this->confirm($id, $all)->assertConflict()->assertJsonPath('code', 'rep_active');

        $this->closeAccount();
        $this->confirm($id, $all)->assertOk()->assertJsonPath('discrepancies.0.difference', -20);
        $this->confirm($id, $all)->assertConflict()->assertJsonPath('code', 'invalid_status');
        $this->postJson(self::URL."/{$id}/cancel", ['reason' => 'x'])->assertConflict();
        $this->confirm(999, $all)->assertNotFound();
    }

    public function test_the_list_is_newest_first_and_filtered(): void
    {
        $first = $this->ask();
        $this->travel(1)->hours();
        $second = $this->ask();
        $this->postJson(self::URL."/{$second}/cancel", ['reason' => 'x'])->assertOk();
        $ids = fn (string $query = ''): array => $this->getJson(self::URL.$query)->assertOk()->json('data.*.id');

        $this->assertSame([$second, $first], $ids());
        $this->assertSame([$first], $ids('?status=REQUESTED'));
        $this->assertSame([$second, $first], $ids("?rep_id={$this->rep->id}"));
        $this->assertSame([], $ids('?from=2027-03-11'));
        $this->getJson(self::URL.'?status=GONE')->assertUnprocessable()->assertJsonValidationErrors('status');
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

    public function test_an_open_request_shows_before_the_account_is_closed(): void
    {
        $id = $this->ask();
        $this->signIn(User::factory()->withRole(SystemRole::It)->create());

        $this->getJson("/api/v1/users/{$this->rep->id}/deactivation-preview")->assertOk()
            ->assertJsonPath('data.pending_documents', [['type' => 'withdraw_request', 'id' => $id, 'status' => 'REQUESTED']]);
    }

    /**
     * Ten of the serum and five of the flyer, unless other lines are given.
     *
     * @param  ?array<int, array{Batch, int}>  $lines
     * @param  array<string, mixed>  $fields
     * @return TestResponse<Response>
     */
    private function request(?array $lines = null, array $fields = []): TestResponse
    {
        return $this->postJson(self::URL, [
            'rep_id' => $this->rep->id,
            'to_location_id' => $this->warehouse->id,
            'reason' => 'انتهت الحملة',
            'lines' => array_map(
                fn (array $line): array => ['item_id' => $line[0]->item_id, 'batch_id' => $line[0]->id, 'quantity' => $line[1]],
                $lines ?? [[$this->serum, 10], [$this->flyer, 5]],
            ),
            ...$fields,
        ]);
    }

    /**
     * @param  ?array<int, array{Batch, int}>  $lines
     */
    private function ask(?array $lines = null): int
    {
        return $this->request($lines)->assertCreated()->json('data.id');
    }

    /**
     * @param  array<int, array{Batch, int}>  $lines
     * @return TestResponse<Response>
     */
    private function confirm(int $id, array $lines): TestResponse
    {
        return $this->postJson(self::URL."/{$id}/confirm-on-behalf", ['lines' => array_map(
            fn (array $line): array => ['item_id' => $line[0]->item_id, 'batch_id' => $line[0]->id, 'actual_quantity' => $line[1]],
            $lines,
        )]);
    }

    private function closeAccount(): void
    {
        app(SetUserActivation::class)->deactivate($this->rep, 'ترك العمل');
    }

    private function onHand(Location $location, Batch $batch): int
    {
        return (int) StockBalance::query()->where(['location_id' => $location->id, 'batch_id' => $batch->id])->value('on_hand');
    }
}
