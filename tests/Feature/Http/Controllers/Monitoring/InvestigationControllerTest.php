<?php

namespace Tests\Feature\Http\Controllers\Monitoring;

use App\Actions\HandleInvestigation;
use App\Enums\AuditAction;
use App\Enums\DeductionSource;
use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\InvestigationStatus;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Exceptions\ApiException;
use App\Models\AccessLog;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Deduction;
use App\Models\Delegation;
use App\Models\Flag;
use App\Models\Investigation;
use App\Models\InvestigationStage;
use App\Models\MonthClosing;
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

class InvestigationControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/investigations';

    private User $monitoring;

    private User $executive;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();

        $this->monitoring = User::factory()->withRole(SystemRole::Monitoring)->create(['name' => 'رنا']);
        $this->executive = User::factory()->withRole(SystemRole::Executive)->create(['name' => 'المدير']);
        $this->employee = User::factory()->withRole(SystemRole::Logistics)->create(['name' => 'سامر']);
        $this->signIn($this->monitoring);
    }

    // Who may do what

    /**
     * @param  list<SystemRole>  $allowed
     */
    #[DataProvider('operations')]
    public function test_each_operation_is_for_its_own_role(string $method, string $path, array $allowed): void
    {
        $url = self::URL.str_replace('{id}', (string) $this->investigation()->id, $path);

        Auth::forgetGuards();
        $this->json($method, $url)->assertUnauthorized();

        foreach ([SystemRole::Monitoring, SystemRole::Executive, SystemRole::Accounting, SystemRole::It] as $role) {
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
        $both = [SystemRole::Monitoring, SystemRole::Executive];

        return [
            'list' => ['GET', '', $both],
            'open' => ['POST', '', [SystemRole::Monitoring]],
            'read' => ['GET', '/{id}', $both],
            'complete a stage' => ['POST', '/{id}/complete-stage', [SystemRole::Monitoring]],
            'close' => ['POST', '/{id}/close-no-violation', [SystemRole::Monitoring]],
            'submit' => ['POST', '/{id}/submit-for-decision', [SystemRole::Monitoring]],
            'decide' => ['POST', '/{id}/decision', [SystemRole::Executive]],
        ];
    }

    public function test_the_executives_delegate_does_not_see_the_files(): void
    {
        $delegate = User::factory()->withRole(SystemRole::SalesManager)->create();
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $delegate->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);
        $this->signIn($delegate);

        $this->getJson(self::URL)->assertForbidden();
        $this->decide($this->investigation(7), ['text' => 'x'])->assertForbidden();
    }

    public function test_a_file_that_does_not_exist_receives_a_404(): void
    {
        $this->getJson(self::URL.'/999')->assertNotFound();
        $this->step('complete-stage', 999, ['stage' => 1, 'summary' => 'x'])->assertNotFound();
        $this->step('close-no-violation', 999, ['reason' => 'x'])->assertNotFound();
        $this->step('submit-for-decision', 999, ['classification' => 'FRAUD', 'proposed_action' => 'x'])->assertNotFound();
        $this->signIn($this->executive);
        $this->step('decision', 999, ['text' => 'x'])->assertNotFound();
    }

    public function test_nobody_sees_or_handles_a_file_about_themselves(): void
    {
        $about = fn (User $subject, array $state = []): Investigation => Investigation::factory()->create(['subject_user_id' => $subject->id, ...$state]);
        $mine = $about($this->monitoring);
        $last = $about($this->monitoring, ['status' => InvestigationStatus::Stage7]);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
        $this->getJson(self::URL."/{$mine->id}")->assertNotFound();
        $this->step('complete-stage', $mine->id, ['stage' => 1, 'summary' => 'x'])->assertNotFound();
        $this->step('close-no-violation', $mine->id, ['reason' => 'x'])->assertNotFound();
        $this->step('submit-for-decision', $last->id, ['classification' => 'FRAUD', 'proposed_action' => 'x'])->assertNotFound();
        $this->assertDatabaseEmpty('access_logs');

        // Someone who came to decide after the file on them was opened.
        $theirs = $about($this->executive, ['status' => InvestigationStatus::AwaitingDecision]);
        $this->signIn($this->executive);
        $this->decide($theirs, ['text' => 'x'])->assertNotFound();
        $this->getJson('/api/v1/me/pending-decisions?kind=INVESTIGATION')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_one_it_is_about_is_not_told_of_the_file_elsewhere(): void
    {
        $flag = Flag::factory()->create(['subject_user_id' => $this->monitoring->id, 'status' => FlagStatus::Escalated]);
        $investigation = Investigation::factory()->create(['subject_user_id' => $this->monitoring->id, 'opened_from_flag_id' => $flag->id, 'title' => 'سر']);
        Deduction::factory()->create(['user_id' => $this->monitoring->id, 'month' => '2027-03', 'source' => DeductionSource::Investigation, 'investigation_id' => $investigation->id]);
        AccessLog::recordView($this->executive, $investigation);

        $this->getJson('/api/v1/qa-flags')->assertOk()->assertJsonPath('data.0.investigation_id', null);
        $this->getJson('/api/v1/me/profile')->assertOk()->assertJsonPath('data.deductions.0.investigation_id', null);
        $this->getJson('/api/v1/access-logs')->assertOk()->assertJsonPath('data.0.entity_title', null);

        // A colleague of the same role does.
        $this->signIn(User::factory()->withRole(SystemRole::Monitoring)->create());
        $this->getJson('/api/v1/qa-flags')->assertOk()->assertJsonPath('data.0.investigation_id', $investigation->id);
        $this->getJson('/api/v1/access-logs')->assertOk()->assertJsonPath('data.0.entity_title', 'سر');
    }

    // Opening

    public function test_monitoring_opens_a_file(): void
    {
        $response = $this->postJson(self::URL, ['subject_user_id' => $this->employee->id, 'title' => 'نقص متكرر', 'description' => 'نقص ثلاث مرات']);

        $id = Investigation::query()->sole()->id;
        $response->assertCreated()->assertJsonPath('data', [
            'id' => $id,
            'subject_user' => ['id' => $this->employee->id, 'name' => 'سامر'],
            'opened_from_flag_id' => null,
            'title' => 'نقص متكرر',
            'status' => 'STAGE_1',
            'stages' => [],
            'classification' => null,
            'proposed_action' => null,
            'close_reason' => null,
            'decision' => null,
            'created_by' => ['id' => $this->monitoring->id, 'name' => 'رنا'],
            'created_at' => '2027-03-10T09:00:00Z',
            'description' => 'نقص ثلاث مرات',
            'access_count' => 0,
        ]);
        $this->assertAudited(AuditAction::InvestigationCreate, $id, [], ['status' => 'STAGE_1']);
        Notification::assertNothingSent();
    }

    public function test_an_agents_or_a_closed_account_may_be_investigated_more_than_once(): void
    {
        $agent = User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => Agent::factory()]);
        $agent->forceFill(['deactivated_at' => now()])->save();

        $this->postJson(self::URL, ['subject_user_id' => $agent->id, 'title' => 'أ'])->assertCreated();
        $this->postJson(self::URL, ['subject_user_id' => $agent->id, 'title' => 'ب'])->assertCreated();
    }

    public function test_no_file_is_opened_about_the_opener_or_whoever_decides(): void
    {
        foreach ([$this->monitoring, $this->executive] as $subject) {
            $this->postJson(self::URL, ['subject_user_id' => $subject->id, 'title' => 'أ'])
                ->assertUnprocessable()->assertJsonValidationErrors(['subject_user_id']);

            $flag = Flag::factory()->create(['subject_user_id' => $subject->id, 'type' => FlagType::Attendance, 'ref_type' => FlagRefType::User, 'ref_id' => $subject->id]);
            $this->postJson("/api/v1/qa-flags/{$flag->id}/decision", ['decision' => 'ESCALATED', 'investigation_title' => 'أ'])
                ->assertUnprocessable()->assertJsonValidationErrors(['decision']);
            $this->assertSame(FlagStatus::Open, $flag->refresh()->status);
        }

        $this->assertDatabaseEmpty('investigations');
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidFiles')]
    public function test_an_invalid_file_receives_a_422(array $body, string $field): void
    {
        $this->postJson(self::URL, ['subject_user_id' => $this->employee->id, 'title' => 'أ', ...$body])
            ->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidFiles(): array
    {
        return [
            'nobody' => [['subject_user_id' => 99999], 'subject_user_id'],
            'no title' => [['title' => ''], 'title'],
            'a long title' => [['title' => str_repeat('أ', 201)], 'title'],
            'a long description' => [['description' => str_repeat('أ', 5001)], 'description'],
        ];
    }

    // Reading

    public function test_opening_a_file_is_logged_and_the_list_is_not(): void
    {
        $investigation = $this->investigation(1, ['title' => 'نقص']);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.access_count', 0);
        $this->assertDatabaseEmpty('access_logs');

        $this->getJson(self::URL."/{$investigation->id}")->assertOk()->assertJsonPath('data.access_count', 0);
        $this->getJson(self::URL."/{$investigation->id}")->assertOk()->assertJsonPath('data.access_count', 1);
        // The views of another kind of file with the same number are not its own.
        AccessLog::query()->create(['user_id' => $this->executive->id, 'entity_type' => 'dispute', 'entity_id' => $investigation->id, 'entity_title' => 'x']);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.access_count', 2);
        $this->assertDatabaseHas('access_logs', ['user_id' => $this->monitoring->id, 'entity_type' => 'investigation', 'entity_id' => $investigation->id, 'entity_title' => 'نقص']);
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_the_list_goes_from_the_newest_and_is_filtered(string $query, array $expected): void
    {
        $files = ['first' => $this->investigation(1, ['title' => 'نقص في المستودع', 'created_at' => now()->subDays(3)])];
        $files['last'] = Investigation::factory()->atStage(7)->create(['title' => 'زيارات', 'subject_user_id' => User::factory()->create(['name' => 'ليلى']), 'created_at' => now()->subDays(2)]);
        $files['waiting'] = Investigation::factory()->awaitingDecision()->create(['title' => '100% نقص', 'created_at' => now()->subDay()]);
        $files['closed'] = Investigation::factory()->create(['title' => 'دوام', 'status' => InvestigationStatus::ClosedNoViolation]);

        $this->getJson(self::URL.'?'.str_replace('{employee}', (string) $this->employee->id, $query))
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
            'in progress or closed' => ['status=IN_PROGRESS&status=CLOSED_NO_VIOLATION', ['closed', 'last', 'first']],
            'one stage' => ['status=STAGE_7', ['last']],
            'person' => ['user_id={employee}', ['first']],
            'title' => ['q='.rawurlencode('نقص'), ['waiting', 'first']],
            'a title with a wildcard' => ['q='.rawurlencode('0%'), ['waiting']],
            'name' => ['q='.rawurlencode('ليلى'), ['last']],
            'name within a status' => ['status=AWAITING_DECISION&q='.rawurlencode('ليلى'), []],
        ];
    }

    public function test_an_invalid_filter_receives_a_422(): void
    {
        $this->getJson(self::URL.'?status=OPEN&user_id=x&sort=title')
            ->assertUnprocessable()->assertJsonValidationErrors(['status.0', 'user_id', 'sort']);
    }

    public function test_the_list_takes_as_many_queries_however_long_it_is(): void
    {
        $count = function (): int {
            Auth::forgetGuards();
            Once::flush();
            $this->actingAs(User::query()->findOrFail($this->monitoring->id), 'clerk');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $decided = function (): void {
            $investigation = Investigation::factory()->create(['status' => InvestigationStatus::Decided, 'decision_text' => 'x', 'decided_by' => User::factory(), 'decided_at' => now()]);
            $stage = InvestigationStage::factory()->create(['investigation_id' => $investigation->id]);
            $stage->attachments()->attach($this->file());
            Deduction::factory()->create(['investigation_id' => $investigation->id]);
        };
        $decided();
        $count();
        $short = $count();

        $decided();
        $decided();

        $this->assertSame($short, $count());
    }

    // Stages

    public function test_a_file_goes_through_its_stages_to_a_decision_with_a_deduction(): void
    {
        $investigation = $this->investigation();
        $file = $this->file();
        $parties = [['name' => 'سامر', 'role' => 'أمين مستودع'], ['name' => 'شاهد', 'role' => null]];
        // MySQL keeps the names of an object by their length.
        $hearings = [['at' => '2027-03-09', 'person' => 'سامر', 'statement' => 'لم أنتبه']];

        $this->complete($investigation, 1, ['attachments' => [$file->id]])->assertOk()
            ->assertJsonPath('data.status', 'STAGE_2')
            ->assertJsonPath('data.stages.0.stage', 1)
            ->assertJsonPath('data.stages.0.summary', 'ملخص 1')
            ->assertJsonPath('data.stages.0.done_by.id', $this->monitoring->id)
            ->assertJsonPath('data.stages.0.done_at', '2027-03-10T09:00:00Z')
            ->assertJsonPath('data.stages.0.attachments.0.upload_id', $file->id);
        $this->complete($investigation, 2)->assertOk()->assertJsonPath('data.stages.1.attachments', []);
        $this->complete($investigation, 3, ['fields' => ['parties' => $parties, 'other' => 'x']])->assertOk()->assertJsonPath('data.stages.2.fields', ['parties' => $parties]);
        $this->complete($investigation, 4, ['fields' => ['hearings' => $hearings]])->assertOk()->assertJsonPath('data.stages.3.fields', ['hearings' => $hearings]);
        $this->complete($investigation, 5, ['fields' => ['root_cause' => 'ضعف المتابعة']])->assertOk()->assertJsonPath('data.stages.4.fields', ['root_cause' => 'ضعف المتابعة']);
        $this->complete($investigation, 6)->assertOk()->assertJsonPath('data.status', 'STAGE_7');

        $this->step('submit-for-decision', $investigation->id, ['classification' => 'NEGLIGENCE', 'proposed_action' => 'إنذار وخصم'])->assertOk()
            ->assertJsonPath('data.status', 'AWAITING_DECISION')
            ->assertJsonPath('data.classification', 'NEGLIGENCE')
            ->assertJsonPath('data.proposed_action', 'إنذار وخصم')
            ->assertJsonPath('data.stages.*.stage', [1, 2, 3, 4, 5, 6, 7])
            ->assertJsonPath('data.stages.6.summary', 'إنذار وخصم');

        $this->signIn($this->executive);
        $response = $this->decide($investigation, ['text' => 'يُخصم منه', 'deduction' => ['amount' => '25.50', 'reason' => 'نقص في العهدة']]);

        $deduction = Deduction::query()->sole();
        $response->assertOk()->assertJsonPath('data.status', 'DECIDED')->assertJsonPath('data.decision', [
            'text' => 'يُخصم منه',
            'deduction_id' => $deduction->id,
            'decided_by' => ['id' => $this->executive->id, 'name' => 'المدير'],
            'decided_at' => '2027-03-10T09:00:00Z',
            'deduction' => ['id' => $deduction->id, 'amount' => '25.50', 'reason' => 'نقص في العهدة', 'month' => '2027-03'],
        ]);
        $this->assertSame(
            [$this->employee->id, DeductionSource::Investigation, $investigation->id, $this->executive->id],
            [$deduction->user_id, $deduction->source, $deduction->investigation_id, $deduction->created_by],
        );
        Notification::assertSentTo($this->employee, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::DeductionRecorded);

        // Monitoring knows that something was deducted, and not how much.
        $this->signIn($this->monitoring);
        $this->getJson(self::URL."/{$investigation->id}")->assertOk()
            ->assertJsonPath('data.decision.deduction_id', $deduction->id)
            ->assertJsonPath('data.decision.deduction', null);
    }

    public function test_a_stage_is_completed_once_and_in_order(): void
    {
        $investigation = $this->investigation();

        $this->complete($investigation, 2)->assertStatus(409)
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'STAGE_1');

        $this->complete($investigation, 1)->assertOk();
        $this->travel(5)->minutes();
        $this->signIn(User::factory()->withRole(SystemRole::Monitoring)->create());

        $this->complete($investigation, 1)->assertStatus(409)
            ->assertJsonPath('current_status', 'STAGE_2')
            ->assertJsonPath('changed_by.id', $this->monitoring->id)
            ->assertJsonPath('changed_at', '2027-03-10T09:00:00Z');
        $this->assertSame(1, InvestigationStage::query()->count());
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidStages')]
    public function test_an_invalid_stage_receives_a_422(array $body, string $field): void
    {
        $this->step('complete-stage', $this->investigation(3)->id, ['stage' => 3, 'summary' => 'x', ...$body])
            ->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidStages(): array
    {
        return [
            'no stage' => [['stage' => null], 'stage'],
            'the last stage' => [['stage' => 7], 'stage'],
            'no summary' => [['summary' => ' '], 'summary'],
            'a long summary' => [['summary' => str_repeat('أ', 5001)], 'summary'],
            'the hearings of another stage' => [['fields' => ['hearings' => [['person' => 'x']]]], 'fields.hearings'],
            'the cause of another stage' => [['fields' => ['root_cause' => 'x']], 'fields.root_cause'],
            'the parties of another stage' => [['stage' => 4, 'fields' => ['parties' => [['name' => 'x']]]], 'fields.parties'],
            'a party without a name' => [['fields' => ['parties' => [['role' => 'x']]]], 'fields.parties.0.name'],
            'a hearing without a person' => [['stage' => 4, 'fields' => ['hearings' => [['at' => '2027-03-01']]]], 'fields.hearings.0.person'],
            'a hearing on no day' => [['stage' => 4, 'fields' => ['hearings' => [['person' => 'x', 'at' => 'today']]]], 'fields.hearings.0.at'],
            'too many files' => [['attachments' => array_fill(0, 11, 'x')], 'attachments'],
        ];
    }

    public function test_only_the_users_own_new_files_are_attached(): void
    {
        $investigation = $this->investigation();
        $used = $this->file();
        InvestigationStage::factory()->create()->attachments()->attach($used);

        $refused = [
            'used' => $used,
            'of someone else' => $this->file($this->executive),
            'for something else' => $this->file(purpose: UploadPurpose::TaskAttachment),
        ];

        foreach ($refused as $why => $file) {
            $this->assertSame(422, $this->complete($investigation, 1, ['attachments' => [$file->id]])->status(), $why);
        }
    }

    // Ends

    public function test_a_file_is_closed_from_any_of_its_stages(): void
    {
        foreach (range(1, 7) as $stage) {
            $investigation = $this->investigation($stage);

            $this->step('close-no-violation', $investigation->id, ['reason' => 'لا دليل'])->assertOk()
                ->assertJsonPath('data.status', 'CLOSED_NO_VIOLATION')
                ->assertJsonPath('data.close_reason', 'لا دليل');
            $this->assertAudited(AuditAction::InvestigationCloseNoViolation, $investigation->id, ['status' => "STAGE_{$stage}"], ['status' => 'CLOSED_NO_VIOLATION']);
        }

        $this->step('close-no-violation', $investigation->id, [])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }

    #[DataProvider('refusedSteps')]
    public function test_a_step_that_the_status_does_not_allow_receives_a_409(InvestigationStatus $status, string $step): void
    {
        $investigation = $this->investigation(1, ['status' => $status]);
        $body = match ($step) {
            'complete-stage' => ['stage' => 6, 'summary' => 'x'],
            'close-no-violation' => ['reason' => 'x'],
            'submit-for-decision' => ['classification' => 'FRAUD', 'proposed_action' => 'x'],
            default => ['text' => 'x', 'deduction' => ['amount' => '1.00', 'reason' => 'x']],
        };
        $this->signIn($step === 'decision' ? $this->executive : $this->monitoring);

        $this->step($step, $investigation->id, $body)->assertStatus(409)->assertJsonPath('code', 'invalid_status');

        $this->assertSame($status, $investigation->refresh()->status);
        $this->assertDatabaseEmpty('deductions');
    }

    /**
     * @return iterable<string, array{InvestigationStatus, string}>
     */
    public static function refusedSteps(): iterable
    {
        $refused = [
            'complete-stage' => [InvestigationStatus::Stage7, InvestigationStatus::AwaitingDecision, InvestigationStatus::Decided, InvestigationStatus::ClosedNoViolation],
            'close-no-violation' => [InvestigationStatus::AwaitingDecision, InvestigationStatus::Decided, InvestigationStatus::ClosedNoViolation],
            'submit-for-decision' => [InvestigationStatus::Stage6, InvestigationStatus::AwaitingDecision, InvestigationStatus::Decided, InvestigationStatus::ClosedNoViolation],
            'decision' => [InvestigationStatus::Stage7, InvestigationStatus::Decided, InvestigationStatus::ClosedNoViolation],
        ];

        foreach ($refused as $step => $statuses) {
            foreach ($statuses as $status) {
                yield "{$step} at {$status->value}" => [$status, $step];
            }
        }
    }

    public function test_submitting_takes_a_classification_and_an_action(): void
    {
        $this->step('submit-for-decision', $this->investigation(7)->id, ['classification' => 'BAD', 'proposed_action' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['classification', 'proposed_action']);
    }

    public function test_the_executive_is_told_of_a_submitted_file_by_its_number_alone(): void
    {
        $investigation = $this->investigation(7, ['title' => 'سر كبير']);
        $this->step('submit-for-decision', $investigation->id, ['classification' => 'FRAUD', 'proposed_action' => 'فصل'])->assertOk();

        Notification::assertSentTo($this->executive, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::InvestigationAwaitingDecision
            && $notification->refId === $investigation->id
            && $notification->body === "ملف رقم {$investigation->id}");
        Notification::assertCount(1);

        $this->signIn($this->executive);
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonPath('data', [[
            'kind' => 'INVESTIGATION',
            'ref_id' => $investigation->id,
            'waiting_since' => now()->toJSON(),
            'delegable' => false,
            'screen' => 'S15',
            'title' => "ملف تحقيق: رقم {$investigation->id}",
            'requested_by' => ['id' => $this->monitoring->id, 'name' => 'رنا'],
            'meta' => [],
            'due_at' => null,
        ]]);

        $this->decide($investigation, ['text' => 'يُفصل'])->assertOk()
            ->assertJsonPath('data.decision.deduction_id', null)
            ->assertJsonPath('data.decision.deduction', null);
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseEmpty('deductions');
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidDecisions')]
    public function test_an_invalid_decision_receives_a_422(array $body, string $field): void
    {
        $investigation = $this->awaiting();
        $this->signIn($this->executive);

        $this->decide($investigation, ['text' => 'x', ...$body])->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidDecisions(): array
    {
        return [
            'no text' => [['text' => ''], 'text'],
            'an empty deduction' => [['deduction' => []], 'deduction.amount'],
            'no amount' => [['deduction' => ['reason' => 'x']], 'deduction.amount'],
            'nothing deducted' => [['deduction' => ['amount' => '0.00', 'reason' => 'x']], 'deduction.amount'],
            'a negative amount' => [['deduction' => ['amount' => '-5.00', 'reason' => 'x']], 'deduction.amount'],
            'no reason' => [['deduction' => ['amount' => '5.00']], 'deduction.reason'],
        ];
    }

    public function test_nothing_is_deducted_from_an_agents_account(): void
    {
        $agent = User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => Agent::factory()]);
        $investigation = $this->awaiting($agent);
        $this->signIn($this->executive);

        $this->decide($investigation, ['text' => 'x', 'deduction' => ['amount' => '5.00', 'reason' => 'x']])
            ->assertUnprocessable()->assertJsonValidationErrors(['deduction']);
        $this->assertSame(InvestigationStatus::AwaitingDecision, $investigation->refresh()->status);
    }

    public function test_a_decision_whose_deduction_is_refused_is_not_taken(): void
    {
        $investigation = $this->awaiting();
        MonthClosing::factory()->create(['month' => '2027-03']);
        $this->signIn($this->executive);

        $this->decide($investigation, ['text' => 'x', 'deduction' => ['amount' => '5.00', 'reason' => 'x']])
            ->assertStatus(409)->assertJsonPath('code', 'month_closed');
        $this->assertSame(InvestigationStatus::AwaitingDecision, $investigation->refresh()->status);
    }

    public function test_two_requests_that_found_the_same_file_do_not_both_take_it(): void
    {
        $handle = app(HandleInvestigation::class);
        $investigation = $this->investigation();
        $waiting = $this->awaiting();
        $deduction = ['text' => 'x', 'deduction' => ['amount' => '5.00', 'reason' => 'x']];

        $handle->completeStage($this->monitoring, $investigation, ['stage' => 1, 'summary' => 'x']);
        $handle->decide($this->executive, $waiting, $deduction);

        // The models still say what they said before the first request.
        $this->assertRefused(fn () => $handle->completeStage($this->monitoring, $investigation, ['stage' => 1, 'summary' => 'x']));
        $this->assertRefused(fn () => $handle->decide($this->executive, $waiting, $deduction));
        $this->assertDatabaseCount('deductions', 1);
    }

    public function test_the_month_is_locked_before_the_file(): void
    {
        $waiting = $this->awaiting();
        DB::enableQueryLog();

        app(HandleInvestigation::class)->decide($this->executive, $waiting, ['text' => 'x', 'deduction' => ['amount' => '5.00', 'reason' => 'x']]);

        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'for update')));
        $this->assertStringContainsString('month_closings', $locks[0]);
        $this->assertStringContainsString('investigations', $locks[1]);
    }

    public function test_the_audit_log_tells_nothing_of_the_content(): void
    {
        $this->postJson(self::URL, ['subject_user_id' => $this->employee->id, 'title' => 'سر-العنوان', 'description' => 'سر-الوصف'])->assertCreated();
        $investigation = Investigation::query()->sole();
        foreach (range(1, 6) as $stage) {
            $this->complete($investigation, $stage, ['summary' => 'سر-الملخص'])->assertOk();
        }
        $this->step('submit-for-decision', $investigation->id, ['classification' => 'FRAUD', 'proposed_action' => 'سر-الإجراء'])->assertOk();
        $this->signIn($this->executive);
        $this->decide($investigation, ['text' => 'سر-القرار', 'deduction' => ['amount' => '77.77', 'reason' => 'سر-السبب']])->assertOk();

        $logs = AuditLog::query()->get();
        $this->assertSame(
            ['investigation.create', ...array_fill(0, 6, 'investigation.complete_stage'), 'investigation.submit_for_decision', 'investigation.decide'],
            array_values($logs->where('entity_type.value', 'investigation')->map(fn (AuditLog $log): string => $log->action->value)->all()),
        );
        $text = (string) json_encode($logs->toArray(), JSON_UNESCAPED_UNICODE);
        foreach (['سر-', 'FRAUD', '77.77'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }

    private function signIn(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'clerk');
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function investigation(int $stage = 1, array $state = []): Investigation
    {
        return Investigation::factory()->atStage($stage)->create(['subject_user_id' => $this->employee->id, 'opened_by' => $this->monitoring->id, ...$state]);
    }

    private function awaiting(?User $subject = null): Investigation
    {
        return Investigation::factory()->awaitingDecision()->create(['subject_user_id' => ($subject ?? $this->employee)->id]);
    }

    private function file(?User $owner = null, UploadPurpose $purpose = UploadPurpose::InvestigationAttachment): Upload
    {
        return Upload::factory()->create(['user_id' => ($owner ?? $this->monitoring)->id, 'purpose' => $purpose]);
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
    private function complete(Investigation $investigation, int $stage, array $body = []): TestResponse
    {
        return $this->step('complete-stage', $investigation->id, ['stage' => $stage, 'summary' => "ملخص {$stage}", ...$body]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    private function decide(Investigation $investigation, array $body): TestResponse
    {
        return $this->step('decision', $investigation->id, $body);
    }

    private function assertRefused(callable $step): void
    {
        try {
            $step();
        } catch (ApiException $refusal) {
            $this->assertSame('invalid_status', $refusal->errorCode->value);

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
