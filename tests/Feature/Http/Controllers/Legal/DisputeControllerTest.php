<?php

namespace Tests\Feature\Http\Controllers\Legal;

use App\Actions\HandleDispute;
use App\Actions\SaveDelivery;
use App\Enums\AuditAction;
use App\Enums\DeliveryStatus;
use App\Enums\DisputeDecisionType;
use App\Enums\DisputeRisk;
use App\Enums\DisputeSource;
use App\Enums\DisputeStatus;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Delegation;
use App\Models\Delivery;
use App\Models\Dispute;
use App\Models\DisputeStage;
use App\Models\Upload;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Once;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class DisputeControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/disputes';

    private User $legal;

    private User $executive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();

        $this->legal = User::factory()->withRole(SystemRole::Legal)->create(['name' => 'رنا']);
        $this->executive = User::factory()->withRole(SystemRole::Executive)->create(['name' => 'المدير']);
        $this->signIn($this->legal);
    }

    // Who may do what

    /**
     * @param  list<SystemRole>  $allowed
     */
    #[DataProvider('operations')]
    public function test_each_operation_is_for_its_own_role(string $method, string $path, array $allowed): void
    {
        $url = self::URL.str_replace('{id}', (string) $this->dispute()->id, $path);

        Auth::forgetGuards();
        $this->json($method, $url)->assertUnauthorized();

        foreach ([SystemRole::Legal, SystemRole::Executive, SystemRole::SalesManager, SystemRole::Monitoring] as $role) {
            $this->signIn(User::factory()->withRole($role)->create());
            $status = $this->json($method, $url)->status();

            in_array($role, $allowed, true) ? $this->assertNotSame(403, $status, $role->value) : $this->assertSame(403, $status, $role->value);
        }
    }

    /**
     * @return array<string, array{string, string, list<SystemRole>}>
     */
    public static function operations(): array
    {
        $both = [SystemRole::Legal, SystemRole::Executive];

        return [
            'list' => ['GET', '', $both],
            'open' => ['POST', '', $both],
            'read' => ['GET', '/{id}', $both],
            'complete a stage' => ['POST', '/{id}/complete-stage', [SystemRole::Legal]],
            'recommend' => ['POST', '/{id}/recommendation', [SystemRole::Legal]],
            'decide' => ['POST', '/{id}/decision', [SystemRole::Executive]],
            'execute' => ['POST', '/{id}/execute', [SystemRole::Legal]],
            'close' => ['POST', '/{id}/close-resolved', [SystemRole::Legal]],
        ];
    }

    public function test_the_executives_delegate_does_not_see_the_files(): void
    {
        $delegate = User::factory()->withRole(SystemRole::SalesManager)->create();
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $delegate->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);
        $awaiting = $this->awaiting();
        $this->signIn($delegate);

        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, ['title' => 'x'])->assertForbidden();
        $this->step('decision', $awaiting->id, ['type' => 'APPROVED_RECOMMENDATION'])->assertForbidden();
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonMissing(['kind' => 'DISPUTE']);
    }

    public function test_a_file_that_does_not_exist_receives_a_404(): void
    {
        $this->getJson(self::URL.'/999')->assertNotFound();
        $this->step('complete-stage', 999, ['stage' => 1, 'summary' => 'x'])->assertNotFound();
        $this->step('recommendation', 999, ['recommendation' => 'x'])->assertNotFound();
        $this->step('execute', 999, ['summary' => 'x'])->assertNotFound();
        $this->step('close-resolved', 999, ['reason' => 'x'])->assertNotFound();
        $this->signIn($this->executive);
        $this->step('decision', 999, ['type' => 'APPROVED_RECOMMENDATION'])->assertNotFound();
    }

    // Opening

    public function test_legal_opens_a_file_on_a_debt(): void
    {
        $delivery = $this->debt();

        $response = $this->postJson(self::URL, ['title' => 'شيك مرتجع', 'description' => 'رُد مرتين', 'delivery_id' => $delivery->id]);

        $id = Dispute::query()->sole()->id;
        $response->assertCreated()->assertJsonPath('data', [
            'id' => $id,
            'title' => 'شيك مرتجع',
            'delivery_id' => $delivery->id,
            'customer' => ['id' => $delivery->customer_id, 'name' => 'صيدلية الشام'],
            'status' => 'STAGE_1',
            'stages' => [],
            'risk' => null,
            'recommendation' => null,
            'decision' => null,
            'close_reason' => null,
            'opened_by' => ['id' => $this->legal->id, 'name' => 'رنا'],
            'created_at' => '2027-03-10T09:00:00Z',
            'description' => 'رُد مرتين',
            'source' => 'DIRECT',
            'referred_by' => null,
            'solutions' => null,
        ]);
        $this->assertAudited(AuditAction::DisputeCreate, $id, [], ['status' => 'STAGE_1']);
        Notification::assertNothingSent();
    }

    public function test_the_executive_opens_a_file_with_a_customer_or_with_nobody(): void
    {
        $customer = Customer::factory()->create();
        $this->signIn($this->executive);

        $this->postJson(self::URL, ['title' => 'أ', 'customer_id' => $customer->id])->assertCreated()
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.delivery_id', null)
            ->assertJsonPath('data.opened_by.id', $this->executive->id);
        $this->postJson(self::URL, ['title' => 'ب'])->assertCreated()->assertJsonPath('data.customer', null);
    }

    public function test_a_file_is_opened_only_on_an_unpaid_debt_without_an_open_one(): void
    {
        $delivery = $this->debt();
        $open = fn (Delivery $delivery): TestResponse => $this->postJson(self::URL, ['title' => 'أ', 'delivery_id' => $delivery->id]);
        $first = $open($delivery)->assertCreated()->json('data.id');

        $open($delivery)->assertConflict()->assertJsonPath('code', 'already_referred');
        $this->step('close-resolved', $first, ['reason' => 'x'])->assertOk();
        $open($delivery)->assertCreated();

        $open($this->debt(['status' => DeliveryStatus::Paid]))->assertConflict()->assertJsonPath('code', 'invalid_status');
    }

    public function test_the_customer_is_the_deliverys(): void
    {
        $delivery = $this->debt();

        $this->postJson(self::URL, ['title' => 'أ', 'delivery_id' => $delivery->id, 'customer_id' => Customer::factory()->create()->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['customer_id']);
        $this->assertDatabaseEmpty('disputes');

        $this->postJson(self::URL, ['title' => 'أ', 'delivery_id' => $delivery->id, 'customer_id' => $delivery->customer_id])->assertCreated();
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidFiles')]
    public function test_an_invalid_file_receives_a_422(array $body, string $field): void
    {
        $this->postJson(self::URL, ['title' => 'أ', ...$body])->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidFiles(): array
    {
        return [
            'no title' => [['title' => ''], 'title'],
            'a long title' => [['title' => str_repeat('أ', 201)], 'title'],
            'a long description' => [['description' => str_repeat('أ', 5001)], 'description'],
            'no such delivery' => [['delivery_id' => 99999], 'delivery_id'],
            'no such customer' => [['customer_id' => 99999], 'customer_id'],
        ];
    }

    public function test_a_referred_debt_tells_who_referred_it(): void
    {
        $delivery = $this->debt();
        $sales = User::factory()->withRole(SystemRole::SalesManager)->create(['name' => 'سامر']);
        $this->signIn($sales);
        $id = $this->postJson("/api/v1/deliveries/{$delivery->id}/refer-dispute", ['note' => 'لا يرد'])->assertOk()->json('data.dispute_id');

        $this->signIn($this->legal);
        $this->getJson(self::URL."/{$id}")->assertOk()
            ->assertJsonPath('data.title', "دين متعثر: صيدلية الشام — {$delivery->reference()}")
            ->assertJsonPath('data.source', 'REFERRAL')
            ->assertJsonPath('data.referred_by', ['id' => $sales->id, 'name' => 'سامر'])
            ->assertJsonPath('data.description', 'لا يرد')
            ->assertJsonPath('data.customer.id', $delivery->customer_id);
        $this->postJson(self::URL, ['title' => 'أ', 'delivery_id' => $delivery->id])->assertConflict()->assertJsonPath('code', 'already_referred');
    }

    // Reading

    public function test_opening_a_file_is_logged_and_the_list_is_not(): void
    {
        $dispute = $this->dispute(1, ['title' => 'شيك']);

        $this->getJson(self::URL)->assertOk();
        $this->assertDatabaseEmpty('access_logs');

        $this->getJson(self::URL."/{$dispute->id}")->assertOk();
        $this->assertDatabaseHas('access_logs', ['user_id' => $this->legal->id, 'entity_type' => 'dispute', 'entity_id' => $dispute->id, 'entity_title' => 'شيك']);
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_the_list_goes_from_the_newest_and_is_filtered(string $query, array $expected): void
    {
        $delivery = $this->debt();
        $files = ['first' => $this->dispute(1, ['title' => 'شيك مرتجع', 'delivery_id' => $delivery->id, 'customer_id' => $delivery->customer_id, 'created_at' => now()->subDays(3)])];
        $files['last'] = $this->dispute(7, ['title' => 'عقد', 'customer_id' => Customer::factory()->create(['name' => 'مشفى النور']), 'created_at' => now()->subDays(2)]);
        $files['waiting'] = Dispute::factory()->awaitingDecision()->create(['title' => '100% شيك', 'created_at' => now()->subDay()]);
        $files['closed'] = Dispute::factory()->create(['title' => 'إيجار', 'status' => DisputeStatus::ClosedResolved]);

        $this->getJson(self::URL.'?'.strtr($query, ['{customer}' => $delivery->customer_id, '{delivery}' => $delivery->id]))
            ->assertOk()
            ->assertJsonPath('data.*.id', array_map(fn (string $name): int => $files[$name]->id, $expected));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'all' => ['', ['closed', 'waiting', 'last', 'first']],
            'oldest first' => ['sort=created_at', ['first', 'last', 'waiting', 'closed']],
            'in progress' => ['status=IN_PROGRESS', ['last', 'first']],
            'in progress or closed' => ['status=IN_PROGRESS&status=CLOSED_RESOLVED', ['closed', 'last', 'first']],
            'one stage' => ['status=STAGE_7', ['last']],
            'customer' => ['customer_id={customer}', ['first']],
            'delivery' => ['delivery_id={delivery}', ['first']],
            'title' => ['q='.rawurlencode('شيك'), ['waiting', 'first']],
            'a title with a wildcard' => ['q='.rawurlencode('0%'), ['waiting']],
            'name' => ['q='.rawurlencode('النور'), ['last']],
            'name within a status' => ['status=AWAITING_DECISION&q='.rawurlencode('النور'), []],
        ];
    }

    public function test_an_invalid_filter_receives_a_422(): void
    {
        $this->getJson(self::URL.'?status=OPEN&customer_id=x&delivery_id=x&sort=title')
            ->assertUnprocessable()->assertJsonValidationErrors(['status.0', 'customer_id', 'delivery_id', 'sort']);
    }

    public function test_the_list_takes_as_many_queries_however_long_it_is(): void
    {
        $count = function (): int {
            Auth::forgetGuards();
            Once::flush();
            $this->actingAs(User::query()->findOrFail($this->legal->id), 'clerk');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $decided = function (): void {
            $dispute = $this->dispute(7, [
                'customer_id' => Customer::factory(), 'opened_by' => User::factory(), 'decision_type' => DisputeDecisionType::OtherSolution,
                'decision_text' => 'x', 'decision_reason' => 'x', 'decided_by' => User::factory(), 'decided_at' => now(),
            ]);
            DisputeStage::factory()->create(['dispute_id' => $dispute->id])->attachments()->attach($this->file());
        };
        $decided();
        $count();
        $short = $count();

        $decided();
        $decided();

        $this->assertSame($short, $count());
    }

    // Stages

    public function test_a_file_goes_through_its_stages_until_the_decision_is_carried_out(): void
    {
        $dispute = $this->dispute();
        $file = $this->file();

        $this->complete($dispute, 1, ['attachments' => [$file->id]])->assertOk()
            ->assertJsonPath('data.status', 'STAGE_2')
            ->assertJsonPath('data.stages.0.stage', 1)
            ->assertJsonPath('data.stages.0.summary', 'ملخص 1')
            ->assertJsonPath('data.stages.0.done_by.id', $this->legal->id)
            ->assertJsonPath('data.stages.0.done_at', '2027-03-10T09:00:00Z')
            ->assertJsonPath('data.stages.0.attachments.0.upload_id', $file->id);
        $this->complete($dispute, 2)->assertOk();
        $this->complete($dispute, 3)->assertOk()->assertJsonPath('data.risk', null);
        $this->complete($dispute, 4, ['risk' => ['level' => 'HIGH', 'value' => '1500.00']])->assertOk()
            ->assertJsonPath('data.risk', ['level' => 'HIGH', 'value' => '1500.00'])
            ->assertJsonPath('data.solutions', null);
        $this->complete($dispute, 5)->assertOk()
            ->assertJsonPath('data.status', 'STAGE_6')
            ->assertJsonPath('data.solutions', 'ملخص 5')
            ->assertJsonPath('data.risk.level', 'HIGH');

        $this->step('recommendation', $dispute->id, ['recommendation' => 'تقسيط الدين'])->assertOk()
            ->assertJsonPath('data.status', 'AWAITING_DECISION')
            ->assertJsonPath('data.recommendation', 'تقسيط الدين')
            ->assertJsonPath('data.stages.5.summary', 'تقسيط الدين');

        $this->signIn($this->executive);
        $this->step('decision', $dispute->id, ['type' => 'APPROVED_RECOMMENDATION'])->assertOk()
            ->assertJsonPath('data.status', 'STAGE_7')
            ->assertJsonPath('data.decision', [
                'type' => 'APPROVED_RECOMMENDATION',
                'text' => 'تقسيط الدين',
                'reason' => null,
                'decided_by' => ['id' => $this->executive->id, 'name' => 'المدير'],
                'decided_at' => '2027-03-10T09:00:00Z',
            ]);

        $this->signIn($this->legal);
        $this->step('execute', $dispute->id, ['summary' => 'وُقّع الاتفاق'])->assertOk()
            ->assertJsonPath('data.status', 'CLOSED')
            ->assertJsonPath('data.close_reason', null)
            ->assertJsonPath('data.stages.*.stage', [1, 2, 3, 4, 5, 6, 7])
            ->assertJsonPath('data.stages.6.summary', 'وُقّع الاتفاق');
        $this->assertEquals(now(), $dispute->refresh()->closed_at);
    }

    public function test_the_executive_may_choose_another_solution_even_in_a_file_they_opened(): void
    {
        $delivery = $this->debt();
        $dispute = $this->awaiting(['opened_by' => $this->executive->id, 'delivery_id' => $delivery->id]);
        $this->signIn($this->executive);

        $this->step('decision', $dispute->id, ['type' => 'OTHER_SOLUTION', 'text' => 'يُشطب الدين', 'reason' => 'أُغلقت الصيدلية'])->assertOk()
            ->assertJsonPath('data.decision.type', 'OTHER_SOLUTION')
            ->assertJsonPath('data.decision.text', 'يُشطب الدين')
            ->assertJsonPath('data.decision.reason', 'أُغلقت الصيدلية');

        $this->assertSame(DeliveryStatus::Unpaid, $delivery->refresh()->status);
        Notification::assertNothingSent();
    }

    public function test_the_value_at_risk_may_be_unknown(): void
    {
        $this->complete($this->dispute(4), 4, ['risk' => ['level' => 'LOW']])->assertOk()->assertJsonPath('data.risk', ['level' => 'LOW', 'value' => null]);
    }

    public function test_a_stage_is_completed_once_and_in_order(): void
    {
        $dispute = $this->dispute();

        $this->complete($dispute, 2)->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'STAGE_1');

        $this->complete($dispute, 1)->assertOk();
        $this->travel(5)->minutes();
        $this->signIn(User::factory()->withRole(SystemRole::Legal)->create());

        $this->complete($dispute, 1)->assertConflict()
            ->assertJsonPath('current_status', 'STAGE_2')
            ->assertJsonPath('changed_by.id', $this->legal->id)
            ->assertJsonPath('changed_at', '2027-03-10T09:00:00Z');
        $this->assertDatabaseCount('dispute_stages', 1);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidStages')]
    public function test_an_invalid_stage_receives_a_422(array $body, string $field): void
    {
        $this->step('complete-stage', $this->dispute(4)->id, ['stage' => 4, 'summary' => 'x', 'risk' => ['level' => 'LOW'], ...$body])
            ->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidStages(): array
    {
        return [
            'no stage' => [['stage' => null], 'stage'],
            'the stage of the recommendation' => [['stage' => 6], 'stage'],
            'no summary' => [['summary' => ' '], 'summary'],
            'a long summary' => [['summary' => str_repeat('أ', 5001)], 'summary'],
            'no risk' => [['risk' => null], 'risk.level'],
            'a risk without a level' => [['risk' => ['value' => '5.00']], 'risk.level'],
            'an unknown level' => [['risk' => ['level' => 'HUGE']], 'risk.level'],
            'a negative value' => [['risk' => ['level' => 'LOW', 'value' => '-5.00']], 'risk.value'],
            'the risk of another stage' => [['stage' => 3], 'risk'],
            'too many files' => [['attachments' => array_fill(0, 11, 'x')], 'attachments'],
        ];
    }

    public function test_only_the_users_own_new_files_are_attached(): void
    {
        $dispute = $this->dispute();
        $used = $this->file();
        DisputeStage::factory()->create()->attachments()->attach($used);

        $refused = [
            'used' => $used,
            'of someone else' => $this->file($this->executive),
            'for something else' => $this->file(purpose: UploadPurpose::TaskAttachment),
        ];

        foreach ($refused as $why => $file) {
            $this->assertSame(422, $this->complete($dispute, 1, ['attachments' => [$file->id]])->status(), $why);
        }
    }

    // Ends

    public function test_a_file_is_closed_from_any_stage_before_the_decision(): void
    {
        foreach (range(1, 6) as $stage) {
            $dispute = $this->dispute($stage);

            $this->step('close-resolved', $dispute->id, ['reason' => 'سُدد الدين'])->assertOk()
                ->assertJsonPath('data.status', 'CLOSED_RESOLVED')
                ->assertJsonPath('data.close_reason', 'سُدد الدين');
            $this->assertAudited(AuditAction::DisputeCloseResolved, $dispute->id, ['status' => "STAGE_{$stage}"], ['status' => 'CLOSED_RESOLVED']);
            $this->assertEquals(now(), $dispute->refresh()->closed_at);
        }
    }

    #[DataProvider('refusedSteps')]
    public function test_a_step_that_the_status_does_not_allow_receives_a_409(DisputeStatus $status, string $step): void
    {
        $dispute = $this->dispute(1, ['status' => $status]);
        $body = match ($step) {
            'complete-stage' => ['stage' => 5, 'summary' => 'x'],
            'recommendation' => ['recommendation' => 'x'],
            'decision' => ['type' => 'APPROVED_RECOMMENDATION'],
            'execute' => ['summary' => 'x'],
            default => ['reason' => 'x'],
        };
        $this->signIn($step === 'decision' ? $this->executive : $this->legal);

        $this->step($step, $dispute->id, $body)->assertConflict()->assertJsonPath('code', 'invalid_status');

        $this->assertSame($status, $dispute->refresh()->status);
        $this->assertDatabaseEmpty('dispute_stages');
    }

    /**
     * @return iterable<string, array{DisputeStatus, string}>
     */
    public static function refusedSteps(): iterable
    {
        $ended = DisputeStatus::closed();
        $refused = [
            'complete-stage' => [DisputeStatus::Stage6, DisputeStatus::Stage7, DisputeStatus::AwaitingDecision, ...$ended],
            'recommendation' => [DisputeStatus::Stage5, DisputeStatus::Stage7, DisputeStatus::AwaitingDecision, ...$ended],
            'decision' => [DisputeStatus::Stage6, DisputeStatus::Stage7, ...$ended],
            'execute' => [DisputeStatus::Stage6, DisputeStatus::AwaitingDecision, ...$ended],
            'close-resolved' => [DisputeStatus::Stage7, DisputeStatus::AwaitingDecision, ...$ended],
        ];

        foreach ($refused as $step => $statuses) {
            foreach ($statuses as $status) {
                yield "{$step} at {$status->value}" => [$status, $step];
            }
        }
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  list<string>  $fields
     */
    #[DataProvider('invalidSteps')]
    public function test_an_invalid_step_receives_a_422(string $step, DisputeStatus $status, array $body, array $fields): void
    {
        $this->signIn($step === 'decision' ? $this->executive : $this->legal);

        $this->step($step, $this->dispute(1, ['status' => $status])->id, $body)->assertUnprocessable()->assertJsonValidationErrors($fields);
    }

    /**
     * @return array<string, array{string, DisputeStatus, array<string, mixed>, list<string>}>
     */
    public static function invalidSteps(): array
    {
        $long = str_repeat('أ', 5001);
        $waiting = DisputeStatus::AwaitingDecision;

        return [
            'no recommendation' => ['recommendation', DisputeStatus::Stage6, [], ['recommendation']],
            'a long recommendation' => ['recommendation', DisputeStatus::Stage6, ['recommendation' => $long], ['recommendation']],
            'no type' => ['decision', $waiting, [], ['type']],
            'an unknown type' => ['decision', $waiting, ['type' => 'NO'], ['type']],
            'a solution of nothing' => ['decision', $waiting, ['type' => 'OTHER_SOLUTION'], ['text', 'reason']],
            'a long reason' => ['decision', $waiting, ['type' => 'OTHER_SOLUTION', 'text' => 'x', 'reason' => str_repeat('أ', 1001)], ['reason']],
            'another text for the recommendation' => ['decision', $waiting, ['type' => 'APPROVED_RECOMMENDATION', 'text' => 'x'], ['text']],
            'nothing done' => ['execute', DisputeStatus::Stage7, [], ['summary']],
            'a close without a reason' => ['close-resolved', DisputeStatus::Stage1, [], ['reason']],
        ];
    }

    public function test_the_executive_is_told_of_a_recommendation_by_the_files_number_alone(): void
    {
        $dispute = $this->dispute(6, ['title' => 'سر كبير']);
        $this->step('recommendation', $dispute->id, ['recommendation' => 'مقاضاة'])->assertOk();

        Notification::assertSentTo($this->executive, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::DisputeAwaitingDecision
            && $notification->refId === $dispute->id
            && $notification->body === "ملف رقم {$dispute->id}");
        Notification::assertCount(1);

        $this->signIn($this->executive);
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonPath('data', [[
            'kind' => 'DISPUTE',
            'ref_id' => $dispute->id,
            'waiting_since' => now()->toJSON(),
            'delegable' => false,
            'screen' => 'I21',
            'title' => "نزاع: رقم {$dispute->id}",
            'requested_by' => ['id' => $this->legal->id, 'name' => 'رنا'],
            'meta' => [],
            'due_at' => null,
        ]]);

        $this->step('decision', $dispute->id, ['type' => 'APPROVED_RECOMMENDATION'])->assertOk();
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonCount(0, 'data');
    }

    // Two at once

    public function test_two_requests_that_found_the_same_file_do_not_both_take_it(): void
    {
        $handle = app(HandleDispute::class);
        $dispute = $this->dispute();
        $waiting = $this->awaiting();

        // The models still say what they said before the first request.
        $steps = [
            fn () => $handle->completeStage($this->legal, $dispute, ['stage' => 1, 'summary' => 'x']),
            fn () => $handle->decide($this->executive, $waiting, ['type' => 'APPROVED_RECOMMENDATION']),
            fn () => $handle->execute($this->legal, $waiting, 'x'),
        ];

        foreach ($steps as $step) {
            $step();
            $this->assertRefused('invalid_status', $step);
        }
    }

    public function test_a_debt_is_not_both_referred_and_opened(): void
    {
        $delivery = $this->debt();
        $refer = fn () => app(SaveDelivery::class)->refer($this->executive, $delivery, null);
        $open = fn () => app(HandleDispute::class)->open($this->legal, ['title' => 'x', 'delivery_id' => $delivery->id]);
        DB::enableQueryLog();

        $open();
        $this->assertRefused('already_referred', $refer);
        $this->assertDatabaseCount('disputes', 1);

        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'for update')));
        $this->assertStringContainsString('`deliveries`', $locks[0]);
    }

    // Secrecy

    public function test_the_audit_log_tells_nothing_of_the_content(): void
    {
        $this->postJson(self::URL, ['title' => 'سر-العنوان', 'description' => 'سر-الوصف'])->assertCreated();
        $dispute = Dispute::query()->sole();
        foreach (range(1, 5) as $stage) {
            $this->complete($dispute, $stage, ['summary' => 'سر-الملخص', ...($stage === 4 ? ['risk' => ['level' => DisputeRisk::Medium->value, 'value' => '77.77']] : [])])->assertOk();
        }
        $this->step('recommendation', $dispute->id, ['recommendation' => 'سر-التوصية'])->assertOk();
        $this->signIn($this->executive);
        $this->step('decision', $dispute->id, ['type' => 'OTHER_SOLUTION', 'text' => 'سر-القرار', 'reason' => 'سر-السبب'])->assertOk();
        $this->signIn($this->legal);
        $this->step('execute', $dispute->id, ['summary' => 'سر-التنفيذ'])->assertOk();

        $logs = AuditLog::query()->get();
        $this->assertSame(
            ['dispute.create', ...array_fill(0, 5, 'dispute.complete_stage'), 'dispute.recommend', 'dispute.decide', 'dispute.execute'],
            array_values($logs->where('entity_type.value', 'dispute')->map(fn (AuditLog $log): string => $log->action->value)->all()),
        );
        $text = (string) json_encode($logs->toArray(), JSON_UNESCAPED_UNICODE);
        foreach (['سر-', 'MEDIUM', '77.77', 'OTHER_SOLUTION'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }

    private function signIn(User $user): void
    {
        Auth::forgetGuards();
        Once::flush();
        $this->actingAs($user, 'clerk');
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function dispute(int $stage = 1, array $state = []): Dispute
    {
        return Dispute::factory()->atStage($stage)->create(['opened_by' => $this->legal->id, 'source' => DisputeSource::Direct, ...$state]);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function awaiting(array $state = []): Dispute
    {
        return Dispute::factory()->awaitingDecision()->create(['opened_by' => $this->legal->id, ...$state]);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function debt(array $state = []): Delivery
    {
        return Delivery::factory()->create(['customer_id' => Customer::factory()->create(['name' => 'صيدلية الشام']), ...$state]);
    }

    private function file(?User $owner = null, UploadPurpose $purpose = UploadPurpose::DisputeAttachment): Upload
    {
        return Upload::factory()->create(['user_id' => ($owner ?? $this->legal)->id, 'purpose' => $purpose]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    private function step(string $step, int $id, array $body): TestResponse
    {
        return $this->postJson(self::URL."/{$id}/{$step}", $body);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    private function complete(Dispute $dispute, int $stage, array $body = []): TestResponse
    {
        return $this->step('complete-stage', $dispute->id, ['stage' => $stage, 'summary' => "ملخص {$stage}", ...$body]);
    }

    private function assertRefused(string $code, callable $step): void
    {
        try {
            $step();
        } catch (ApiException $refusal) {
            $this->assertSame($code, $refusal->errorCode->value);

            return;
        }

        $this->fail('The second request was taken.');
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function assertAudited(AuditAction $action, int $id, array $before, array $after): void
    {
        $log = AuditLog::query()->where(['action' => $action, 'entity_id' => $id])->sole();

        $this->assertSame([$before, $after], [(array) $log->before, (array) $log->after]);
    }
}
