<?php

namespace Tests\Feature\Http\Controllers\Stock;

use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\ListKey;
use App\Enums\NotificationType;
use App\Enums\StockMovementKind;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Enums\UserType;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\DamageReport;
use App\Models\Delegation;
use App\Models\Governorate;
use App\Models\ListEntry;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockHold;
use App\Models\StockMovement;
use App\Models\Upload;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

class DamageReportControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/damage-reports';

    private User $manager;

    private ListEntry $reason;

    private Batch $serum;

    private Batch $cream;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->withRole(SystemRole::SalesManager)->create();
        $this->reason = ListEntry::factory()->create(['list_key' => ListKey::DamageReasons]);
        $this->serum = $this->batch('serum');
        $this->cream = $this->batch('cream');

        foreach ([$this->warehouse, $this->store] as $place) {
            $this->receive($this->serum, $place, 100);
            $this->receive($this->cream, $place, 50);
        }
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->postJson(self::URL.'/1/decision')->assertUnauthorized();
    }

    public function test_each_action_receives_a_403_without_its_permission(): void
    {
        $this->postJson(self::URL.'/1/decision')->assertForbidden();

        $this->signIn($this->manager);

        $this->postJson(self::URL)->assertForbidden();
    }

    public function test_logistics_reports_from_a_warehouse_with_a_201_and_the_units_are_held(): void
    {
        Notification::fake();
        $photo = $this->photo($this->logistics);

        $response = $this->report($this->warehouse, [[$this->serum, 10]], ['note' => 'كسر', 'attachments' => [$photo->id]])
            ->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.reason.id', $this->reason->id)
            ->assertJsonPath('data.lines.0.quantity', 10)
            ->assertJsonPath('data.attachments.0.upload_id', $photo->id)
            ->assertJsonPath('data.responsibility', null)
            ->assertJsonPath('data.decided_by', null);

        $this->assertSame(sprintf('DMG-%06d', $response->json('data.id')), $response->json('data.reference'));
        $this->assertSame([100, 10], $this->stock($this->warehouse, $this->serum));
        $this->assertSame(AuditAction::DamageReportCreate, AuditLog::query()->sole()->action);
        Notification::assertSentTo($this->manager, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::DamageReported);
    }

    public function test_an_agent_reports_from_their_own_store_with_a_201_and_else_receives_a_422(): void
    {
        $this->signIn($this->agentUser);

        $this->report($this->warehouse, [[$this->serum, 1]])->assertUnprocessable()->assertJsonValidationErrors(['location_id']);
        $this->report($this->store, [[$this->serum, 1]])->assertCreated()->assertJsonPath('data.location.type', 'AGENT');
    }

    public function test_more_than_is_available_receives_a_422_and_holds_nothing(): void
    {
        $this->report($this->warehouse, [[$this->serum, 60]])->assertCreated();

        $this->report($this->warehouse, [[$this->cream, 5], [$this->serum, 41]])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'insufficient_stock')
            ->assertJsonValidationErrors(['lines.1.quantity']);

        $this->assertSame(1, DamageReport::query()->count());
        $this->assertSame([50, 0], $this->stock($this->warehouse, $this->cream));
    }

    public function test_a_suspended_batch_may_be_reported(): void
    {
        $this->serum->forceFill(['status' => BatchStatus::Suspended])->save();

        $this->report($this->warehouse, [[$this->serum, 1]])->assertCreated();
    }

    public function test_bad_fields_receive_a_422(): void
    {
        $other = ListEntry::factory()->create();
        $used = $this->photo($this->logistics);
        $this->report($this->warehouse, [[$this->serum, 1]], ['attachments' => [$used->id]])->assertCreated();

        $this->report($this->warehouse, [[$this->serum, 1], [$this->serum, 1]], [
            'reason_id' => $other->id,
            'attachments' => [$used->id, $this->photo($this->manager)->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['reason_id', 'attachments.0', 'attachments.1', 'lines.1.batch_id']);

        $this->report($this->store, [[$this->serum, 1]])->assertUnprocessable()->assertJsonValidationErrors(['location_id']);
    }

    public function test_damaged_units_leave_the_stock_with_a_200_and_the_agent_is_told(): void
    {
        $this->signIn($this->agentUser);
        $report = $this->created($this->store, [[$this->serum, 10], [$this->cream, 5]]);
        $this->signIn($this->manager);
        Notification::fake();

        $this->decide($report, ['decision' => 'DAMAGED', 'responsibility' => 'AGENT'])->assertOk()
            ->assertJsonPath('data.status', 'DAMAGED')
            ->assertJsonPath('data.responsibility', 'AGENT')
            ->assertJsonPath('data.decided_by.id', $this->manager->id)
            ->assertJsonPath('data.on_behalf_of', null);

        $this->assertSame([90, 0], $this->stock($this->store, $this->serum));
        $this->assertSame([45, 0], $this->stock($this->store, $this->cream));
        $this->assertSame(2, StockMovement::query()->where('kind', StockMovementKind::Damage)->whereNull('to_location_id')->count());
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::DamageReportDecide)->count());
        Notification::assertSentTo($this->agentUser, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::ReturnDecided && $sent->refId === null);
    }

    public function test_rejected_units_are_available_again_and_nothing_moves(): void
    {
        $report = $this->created($this->warehouse, [[$this->serum, 10]]);
        $this->signIn($this->manager);
        $movements = StockMovement::query()->count();

        $this->decide($report, ['decision' => 'REJECTED', 'responsibility' => 'OTHER', 'reason' => 'سليمة'])->assertOk()
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.responsibility', null)
            ->assertJsonPath('data.decision_reason', 'سليمة');

        $this->assertSame([100, 0], $this->stock($this->warehouse, $this->serum));
        $this->assertSame($movements, StockMovement::query()->count());
        $this->assertSame(0, StockHold::query()->whereNull('released_at')->count());
    }

    public function test_a_decision_without_what_it_needs_receives_a_422(): void
    {
        $report = $this->created($this->warehouse, [[$this->serum, 10]]);
        $this->signIn($this->manager);

        $this->decide($report, [])->assertUnprocessable()->assertJsonValidationErrors(['decision']);
        $this->decide($report, ['decision' => 'RESTOCKED'])->assertUnprocessable()->assertJsonValidationErrors(['decision']);
        $this->decide($report, ['decision' => 'DAMAGED'])->assertUnprocessable()->assertJsonValidationErrors(['responsibility']);
        // Only an agent's own damage is the agent's doing.
        $this->decide($report, ['decision' => 'DAMAGED', 'responsibility' => 'AGENT'])->assertUnprocessable()->assertJsonValidationErrors(['responsibility']);
        $this->decide($report, ['decision' => 'REJECTED'])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }

    public function test_deciding_again_receives_a_409_with_the_first_decision(): void
    {
        $report = $this->created($this->warehouse, [[$this->serum, 10]]);
        $this->signIn($this->manager);
        $this->decide($report, ['decision' => 'REJECTED', 'reason' => 'سليمة'])->assertOk();

        $this->decide($report, ['decision' => 'DAMAGED', 'responsibility' => 'WAREHOUSE'])->assertConflict()
            ->assertJsonPath('code', 'already_decided')
            ->assertJsonPath('current_status', 'REJECTED')
            ->assertJsonPath('decided_by.id', $this->manager->id)
            ->assertJsonPath('reason', 'سليمة');
        $this->assertSame([100, 0], $this->stock($this->warehouse, $this->serum));
    }

    public function test_a_delegate_decides_for_the_executive_but_not_on_their_own_report(): void
    {
        $executive = User::factory()->withRole(SystemRole::Executive)->create();
        $own = $this->created($this->warehouse, [[$this->serum, 1]]);
        $this->signIn($this->agentUser);
        $other = $this->created($this->store, [[$this->serum, 1]]);
        Delegation::factory()->create(['delegator_id' => $executive->id, 'delegate_id' => $this->logistics->id, 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-12']);
        $this->signIn($this->logistics);

        $this->getJson('/api/v1/me/pending-decisions?kind=DAMAGE_REPORT')->assertOk()->assertJsonPath('data.*.ref_id', [$other->id]);
        $this->decide($own, ['decision' => 'REJECTED', 'reason' => 'x'])->assertForbidden()->assertJsonPath('code', 'self_decision_forbidden');
        $this->decide($other, ['decision' => 'REJECTED', 'reason' => 'x'])->assertOk()->assertJsonPath('data.on_behalf_of.id', $executive->id);
    }

    public function test_a_pending_report_waits_in_the_managers_decisions(): void
    {
        $report = $this->created($this->warehouse, [[$this->serum, 1]]);
        $this->signIn($this->manager);

        $this->getJson('/api/v1/me/pending-decisions')->assertOk()
            ->assertJsonPath('data.0.kind', 'DAMAGE_REPORT')
            ->assertJsonPath('data.0.ref_id', $report->id)
            ->assertJsonPath('data.0.screen', 'M08')
            ->assertJsonPath('data.0.delegable', true);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.badges.pending_decisions', 1);
    }

    public function test_each_reader_sees_their_own_reports_else_404(): void
    {
        $warehouse = $this->created($this->warehouse, [[$this->serum, 1]]);
        $this->signIn($this->agentUser);
        $agent = $this->created($this->store, [[$this->serum, 1]]);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.id', [$agent->id]);
        $this->getJson(self::URL."/{$warehouse->id}")->assertNotFound();
        $this->getJson(self::URL."/{$agent->id}")->assertOk()->assertJsonPath('data.lines.0.batch.id', $this->serum->id);

        $this->signIn($this->logistics);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.id', [$warehouse->id]);
        $this->getJson(self::URL."/{$agent->id}")->assertNotFound();

        $this->signIn($this->manager);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson(self::URL.'/999')->assertNotFound();
    }

    public function test_a_custom_role_limited_to_governorates_does_not_see_an_agents_report(): void
    {
        $warehouse = $this->created($this->warehouse, [[$this->serum, 1]]);
        $this->signIn($this->agentUser);
        $agent = $this->created($this->store, [[$this->serum, 1]]);
        $role = Role::create(['name' => 'coordinator', 'label' => 'Coordinator', 'platform' => UserType::Web]);
        $role->givePermissionTo('damage.view');
        $coordinator = User::factory()->hasAttached(Governorate::factory()->create())->create();
        $coordinator->assignRole($role);
        $this->signIn($coordinator);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.id', [$warehouse->id]);
        $this->getJson(self::URL."/{$agent->id}")->assertNotFound();
    }

    public function test_units_held_for_damage_are_still_traced_in_a_suspended_batch(): void
    {
        $this->created($this->warehouse, [[$this->serum, 10]]);
        $this->serum->forceFill(['status' => BatchStatus::Suspended])->save();
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());

        $this->withoutContractCheck()->getJson("/api/v1/batches/{$this->serum->id}/recall-trace")->assertOk()
            ->assertJsonPath('data.holders.0.on_hand', 100)
            ->assertJsonPath('data.batch.on_hand_total', 200);
    }

    public function test_the_list_shows_what_waits_longest_first_and_is_filtered_without_a_query_per_report(): void
    {
        $decided = $this->created($this->warehouse, [[$this->serum, 1]]);
        $this->travel(1)->minutes();
        $older = $this->created($this->warehouse, [[$this->serum, 1]]);
        $this->signIn($this->manager);
        $this->decide($decided, ['decision' => 'REJECTED', 'reason' => 'x'])->assertOk();
        $this->signIn($this->agentUser);
        $this->travel(1)->minutes();
        $newer = $this->created($this->store, [[$this->serum, 1]]);
        $this->signIn($this->manager);
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $this->getJson(self::URL);
        $before = $queries();

        $this->getJson(self::URL)->assertJsonPath('data.*.id', [$older->id, $newer->id, $decided->id]);
        $this->getJson(self::URL.'?sort=-created_at')->assertJsonPath('data.*.id', [$newer->id, $older->id, $decided->id]);
        $this->getJson(self::URL.'?location_type=AGENT')->assertJsonPath('data.*.id', [$newer->id]);
        $this->getJson(self::URL.'?status=REJECTED&location_id='.$this->warehouse->id)->assertJsonPath('data.*.id', [$decided->id]);
        $this->signIn($this->logistics);
        $this->created($this->warehouse, [[$this->cream, 1]]);
        $this->signIn($this->manager);
        $this->assertSame($before, $queries());
    }

    public function test_a_pending_report_shows_before_its_author_is_deactivated(): void
    {
        $report = $this->created($this->warehouse, [[$this->serum, 1]]);
        $this->signIn(User::factory()->withRole(SystemRole::It)->create());

        $this->getJson("/api/v1/users/{$this->logistics->id}/deactivation-preview")->assertOk()
            ->assertJsonPath('data.pending_documents', [['type' => 'damage_report', 'id' => $report->id, 'status' => 'PENDING']]);
    }

    private function photo(User $owner): Upload
    {
        return Upload::factory()->create(['user_id' => $owner->id, 'purpose' => UploadPurpose::DamagePhoto]);
    }

    /**
     * @param  list<array{Batch, int}>  $lines
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function report(Location $location, array $lines, array $data = []): TestResponse
    {
        return $this->postJson(self::URL, [
            'location_id' => $location->id,
            'reason_id' => $this->reason->id,
            'lines' => array_map(fn (array $line): array => ['item_id' => $line[0]->item_id, 'batch_id' => $line[0]->id, 'quantity' => $line[1]], $lines),
            ...$data,
        ]);
    }

    /**
     * @param  list<array{Batch, int}>  $lines
     */
    private function created(Location $location, array $lines): DamageReport
    {
        return DamageReport::query()->findOrFail($this->report($location, $lines)->assertCreated()->json('data.id'));
    }

    /**
     * @param  array<string, string>  $data
     * @return TestResponse<Response>
     */
    private function decide(DamageReport $report, array $data): TestResponse
    {
        return $this->postJson(self::URL."/{$report->id}/decision", $data);
    }

    /**
     * @return array{int, int} On hand, and held of it.
     */
    private function stock(Location $location, Batch $batch): array
    {
        $balance = StockBalance::query()->where(['location_id' => $location->id, 'batch_id' => $batch->id])->sole();

        return [$balance->on_hand, $balance->held];
    }
}
