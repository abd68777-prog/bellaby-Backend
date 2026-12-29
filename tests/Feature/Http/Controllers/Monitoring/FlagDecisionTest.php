<?php

namespace Tests\Feature\Http\Controllers\Monitoring;

use App\Actions\DecideFlag;
use App\Enums\AuditAction;
use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\InvestigationStatus;
use App\Enums\SystemRole;
use App\Enums\VisitPointDisabledReason;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Enums\VisitVerification;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Flag;
use App\Models\Investigation;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class FlagDecisionTest extends StockTestCase
{
    private User $monitoring;

    protected function setUp(): void
    {
        parent::setUp();

        $this->monitoring = User::factory()->withRole(SystemRole::Monitoring)->create();
        $this->signIn($this->monitoring);
    }

    public function test_only_those_who_handle_flags_decide(): void
    {
        $flag = $this->flag();

        // Following the flags is not handling them.
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());
        $this->decide($flag, ['decision' => 'CLEARED'])->assertForbidden();
        Auth::forgetGuards();
        $this->decide($flag, ['decision' => 'CLEARED'])->assertUnauthorized();
        $this->assertSame(FlagStatus::Open, $flag->refresh()->status);
    }

    public function test_a_flag_that_does_not_exist_receives_a_404(): void
    {
        $this->postJson('/api/v1/qa-flags/999/decision', ['decision' => 'CLEARED'])->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidBodies')]
    public function test_an_invalid_decision_receives_a_422(array $body, string $field): void
    {
        $this->decide($this->flag(), $body)->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidBodies(): array
    {
        return [
            'none' => [[], 'decision'],
            'a status that nobody decides' => [['decision' => 'AUTO_CLEARED'], 'decision'],
            'a problem without a note' => [['decision' => 'CONFIRMED'], 'note'],
            'a note too long' => [['decision' => 'CLEARED', 'note' => str_repeat('a', 1001)], 'note'],
            'an investigation without a title' => [['decision' => 'ESCALATED'], 'investigation_title'],
            'a title too long' => [['decision' => 'ESCALATED', 'investigation_title' => str_repeat('a', 201)], 'investigation_title'],
        ];
    }

    /**
     * @param  list<string>  $allowed
     */
    #[DataProvider('kinds')]
    public function test_each_kind_of_flag_takes_its_own_decisions(FlagType $type, FlagRefType $refType, array $allowed): void
    {
        foreach (['CLEARED', 'CONFIRMED', 'ESCALATED'] as $decision) {
            $flag = $this->flag(['type' => $type, 'ref_type' => $refType, 'ref_id' => match ($refType) {
                FlagRefType::Visit => Visit::factory()->create()->id,
                FlagRefType::VisitPoint => VisitPoint::factory()->create()->id,
                default => fake()->unique()->numberBetween(1, 100000),
            }]);

            $response = $this->decide($flag, ['decision' => $decision, 'note' => 'راجعناها', 'investigation_title' => 'ملف']);

            if (in_array($decision, $allowed, true)) {
                $response->assertOk()
                    ->assertJsonPath('data.status', $decision)
                    ->assertJsonPath('data.closed_by.id', $this->monitoring->id)
                    ->assertJsonPath('data.closed_at', '2027-03-10T09:00:00Z')
                    ->assertJsonPath('data.note', 'راجعناها')
                    ->assertJsonPath('data.due_at', null);
            } else {
                $response->assertUnprocessable()->assertJsonValidationErrors(['decision']);
                $this->assertSame(FlagStatus::Open, $flag->refresh()->status);
            }
        }
    }

    /**
     * @return array<string, array{FlagType, FlagRefType, list<string>}>
     */
    public static function kinds(): array
    {
        $all = ['CLEARED', 'CONFIRMED', 'ESCALATED'];

        return [
            'a visit' => [FlagType::OutOfRange, FlagRefType::Visit, ['ESCALATED']],
            'a new point' => [FlagType::NewVisitPoint, FlagRefType::VisitPoint, ['CLEARED', 'CONFIRMED']],
            'a possible duplicate' => [FlagType::DuplicatePoint, FlagRefType::VisitPoint, ['CLEARED', 'ESCALATED']],
            'a day' => [FlagType::AutoClosed, FlagRefType::AttendanceSession, $all],
            'an absence' => [FlagType::Attendance, FlagRefType::User, $all],
            'stock' => [FlagType::StockDiscrepancy, FlagRefType::StockDiscrepancy, $all],
            'a clock' => [FlagType::ClockSkew, FlagRefType::SyncBatch, $all],
        ];
    }

    public function test_escalating_opens_an_investigation_and_leaves_the_visit_waiting(): void
    {
        $visit = Visit::factory()->inSession()->create(['rep_id' => $this->rep->id, 'verification_status' => VisitVerification::Flagged]);
        $flag = $this->flag(['ref_id' => $visit->id]);

        $response = $this->decide($flag, ['decision' => 'ESCALATED', 'investigation_title' => 'مواقع مزوّرة متكررة'])->assertOk();

        $investigation = Investigation::query()->sole();
        $response->assertJsonPath('data.investigation_id', $investigation->id);
        $this->assertSame(
            [$this->rep->id, $flag->id, 'مواقع مزوّرة متكررة', InvestigationStatus::Stage1, $this->monitoring->id],
            [$investigation->subject_user_id, $investigation->opened_from_flag_id, $investigation->title, $investigation->status, $investigation->opened_by],
        );
        $this->assertSame(VisitVerification::Flagged, $visit->refresh()->verification_status);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::InvestigationCreate->value, 'entity_id' => $investigation->id]);

        // The visit is still decided on, and its escalated flag stays so.
        $this->postJson("/api/v1/visits/{$visit->id}/decision", ['decision' => 'CONFIRMED'])->assertOk()->assertJsonPath('data.flags.0.status', 'ESCALATED');
    }

    public function test_clearing_a_new_point_accepts_it(): void
    {
        $point = VisitPoint::factory()->create(['review_state' => VisitPointReviewState::PendingReview]);
        $twin = $this->flag(['type' => FlagType::DuplicatePoint, 'ref_type' => FlagRefType::VisitPoint, 'ref_id' => $point->id]);

        $this->decide($this->newPoint($point), ['decision' => 'CLEARED'])->assertOk();

        $point->refresh();
        $this->assertSame([VisitPointReviewState::Accepted, VisitPointStatus::Active], [$point->review_state, $point->status]);
        // Whether it is a duplicate is another question.
        $this->assertSame(FlagStatus::Open, $twin->refresh()->status);
        $this->assertSame(0, Investigation::query()->count());
    }

    public function test_refusing_a_new_point_disables_it_and_flags_its_visits(): void
    {
        $point = VisitPoint::factory()->create(['review_state' => VisitPointReviewState::PendingReview]);
        $visit = fn (array $attributes, ?VisitPoint $at = null): Visit => Visit::factory()->create(['visit_point_id' => ($at ?? $point)->id, 'rep_id' => $this->rep->id, ...$attributes]);
        $sound = $visit(['verification_status' => VisitVerification::Ok]);
        $confirmed = $visit(['verification_status' => VisitVerification::Confirmed, 'decided_by' => $this->monitoring->id, 'decided_at' => now()]);
        $elsewhere = $visit(['verification_status' => VisitVerification::Ok], VisitPoint::factory()->create());
        $twin = $this->flag(['type' => FlagType::DuplicatePoint, 'ref_type' => FlagRefType::VisitPoint, 'ref_id' => $point->id]);
        $flag = $this->newPoint($point);

        $this->decide($flag, ['decision' => 'CONFIRMED', 'note' => 'لا وجود لها'])->assertOk();

        $point->refresh();
        $this->assertSame(
            [VisitPointReviewState::Rejected, VisitPointStatus::Disabled, VisitPointDisabledReason::Rejected, 'لا وجود لها'],
            [$point->review_state, $point->status, $point->disabled_reason, $point->disabled_note],
        );
        $this->assertSame(
            [VisitVerification::Flagged, VisitVerification::Confirmed, VisitVerification::Ok],
            [$sound->refresh()->verification_status, $confirmed->refresh()->verification_status, $elsewhere->refresh()->verification_status],
        );
        $this->assertSame([FlagStatus::Confirmed, FlagStatus::AutoCleared], [$flag->refresh()->status, $twin->refresh()->status]);

        $audit = AuditLog::query()->where('action', AuditAction::QaFlagDecide)->sole();
        $this->assertSame([$flag->id, 'OPEN', 'CONFIRMED', 'لا وجود لها'], [$audit->entity_id, $audit->before['status'], $audit->after['status'], $audit->after['note']]);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::VisitPointUpdate->value, 'entity_id' => $point->id]);
    }

    public function test_reactivating_a_refused_point_frees_the_visits_it_alone_held(): void
    {
        $point = VisitPoint::factory()->create();
        [$held, $flagged, $escalated] = Visit::factory()->count(3)->create(['visit_point_id' => $point->id, 'rep_id' => $this->rep->id])->all();
        $flagged->update(['verification_status' => VisitVerification::Flagged]);
        $this->flag(['ref_id' => $flagged->id]);
        $escalated->update(['verification_status' => VisitVerification::Flagged]);
        $this->decide($this->flag(['ref_id' => $escalated->id]), ['decision' => 'ESCALATED', 'investigation_title' => 'ملف'])->assertOk();
        $this->decide($this->newPoint($point), ['decision' => 'CONFIRMED', 'note' => 'وهمية'])->assertOk();
        $this->assertSame(VisitVerification::Flagged, $held->refresh()->verification_status);

        $this->withoutContractFields('data.reps')->postJson("/api/v1/visit-points/{$point->id}/reactivate", ['reason' => 'تبين أنها موجودة'])->assertOk();

        // Under investigation, a visit still waits for its decision.
        $this->assertSame(
            [VisitVerification::Ok, VisitVerification::Flagged, VisitVerification::Flagged],
            [$held->refresh()->verification_status, $flagged->refresh()->verification_status, $escalated->refresh()->verification_status],
        );
    }

    public function test_a_closed_flag_receives_a_409_with_who_closed_it(): void
    {
        $flag = $this->flag();
        $this->decide($flag, ['decision' => 'CLEARED'])->assertOk();

        $this->decide($flag, ['decision' => 'CONFIRMED', 'note' => 'لا'])
            ->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'CLEARED')
            ->assertJsonPath('changed_by.id', $this->monitoring->id)
            ->assertJsonPath('changed_at', '2027-03-10T09:00:00Z');

        $gone = $this->flag(['status' => FlagStatus::AutoCleared, 'closed_at' => now(), 'due_at' => null]);
        $this->decide($gone, ['decision' => 'CLEARED'])->assertConflict()->assertJsonPath('code', 'invalid_status')->assertJsonPath('changed_by', null);
    }

    public function test_a_decision_that_another_outran_is_refused_with_the_first(): void
    {
        $first = User::factory()->withRole(SystemRole::Monitoring)->create();
        $decided = $this->flag();
        $cleared = $this->flag();
        // Both were open when the user looked.
        [$seenDecided, $seenCleared] = [Flag::query()->findOrFail($decided->id), Flag::query()->findOrFail($cleared->id)];
        app(DecideFlag::class)->handle($first, $decided, FlagStatus::Confirmed, 'مؤكدة', null);
        Flag::autoClear(Flag::query()->whereKey($cleared->id));

        $refusal = $this->refusalOf($seenDecided);
        $this->assertSame('already_decided', $refusal->errorCode->value);
        $this->assertSame([FlagStatus::Confirmed, 'مؤكدة'], [$refusal->details['current_status'], $refusal->details['reason']]);
        $this->assertTrue($first->is($refusal->details['decided_by']->resource));
        $this->assertSame(['decided_by', 'on_behalf_of'], array_values(array_intersect(['decided_by', 'on_behalf_of'], array_keys($refusal->details))));

        // Nobody decided on this one.
        $this->assertSame('invalid_status', $this->refusalOf($seenCleared)->errorCode->value);
        $this->assertSame(FlagStatus::Confirmed, $decided->refresh()->status);
    }

    private function refusalOf(Flag $flag): ApiException
    {
        try {
            app(DecideFlag::class)->handle($this->monitoring, $flag, FlagStatus::Cleared, null, null);
        } catch (ApiException $refusal) {
            return $refusal;
        }

        $this->fail('The decision was taken.');
    }

    /**
     * On the representative, about the clock of their phone, unless told otherwise.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function flag(array $attributes = []): Flag
    {
        return Flag::factory()->create([
            'subject_user_id' => $this->rep->id,
            ...(isset($attributes['ref_id']) ? [] : ['type' => FlagType::ClockSkew, 'ref_type' => FlagRefType::SyncBatch]),
            ...$attributes,
        ]);
    }

    private function newPoint(VisitPoint $point): Flag
    {
        return $this->flag(['type' => FlagType::NewVisitPoint, 'ref_type' => FlagRefType::VisitPoint, 'ref_id' => $point->id]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    private function decide(Flag $flag, array $body): TestResponse
    {
        return $this->postJson("/api/v1/qa-flags/{$flag->id}/decision", $body);
    }
}
