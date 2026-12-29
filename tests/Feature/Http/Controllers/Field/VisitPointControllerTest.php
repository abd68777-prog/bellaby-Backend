<?php

namespace Tests\Feature\Http\Controllers\Field;

use App\Enums\AuditAction;
use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\ListKey;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Enums\VisitPointDisabledReason;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Enums\VisitVerification;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Flag;
use App\Models\Governorate;
use App\Models\ListEntry;
use App\Models\Role;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class VisitPointControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/visit-points';

    private User $monitoring;

    private Governorate $aleppo;

    private Governorate $homs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aleppo = Governorate::factory()->create(['name' => 'حلب']);
        $this->homs = Governorate::factory()->create(['name' => 'حمص']);
        $this->rep->governorates()->attach($this->aleppo);
        $this->monitoring = User::factory()->withRole(SystemRole::Monitoring)->create();
        $this->signIn($this->monitoring);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->patchJson(self::URL.'/1')->assertUnauthorized();

        foreach (['/merge', '/reject-visits', '/1/reject-visits', '/1/reactivate'] as $path) {
            $this->postJson(self::URL.$path)->assertUnauthorized();
        }
    }

    public function test_each_change_receives_a_403_without_its_permission(): void
    {
        $point = $this->point();
        $this->signIn(User::factory()->withRole(SystemRole::SalesManager)->create());

        $this->patchJson(self::URL."/{$point->id}")->assertForbidden();

        foreach (['/merge', '/reject-visits', "/{$point->id}/reject-visits", "/{$point->id}/reactivate"] as $path) {
            $this->postJson(self::URL.$path)->assertForbidden();
        }

        $this->signIn(User::factory()->withRole(SystemRole::Accounting)->create());
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_a_representative_and_a_supervisor_see_their_governorates_only(): void
    {
        $near = $this->point(['name' => 'الأمل']);
        $far = $this->point(['name' => 'البعيدة', 'governorate_id' => $this->homs->id]);
        $supervisor = User::factory()->withRole(SystemRole::Supervisor)->create();
        $supervisor->governorates()->attach($this->homs);

        $this->assertSame([$near->id, $far->id], $this->ids());

        $this->signIn($this->rep);
        $this->assertSame([$near->id], $this->ids());
        $this->withoutContractFields('data.reps')->getJson(self::URL."/{$near->id}")->assertOk();
        $this->getJson(self::URL."/{$far->id}")->assertNotFound();

        $this->signIn($supervisor);
        $this->assertSame([$far->id], $this->ids());
        $this->getJson(self::URL."/{$near->id}")->assertNotFound();
    }

    public function test_a_point_shows_its_visits_without_the_rejected_ones(): void
    {
        $point = $this->point(['address' => 'الجميلية']);
        $other = User::factory()->rep()->create(['name' => 'ليلى']);
        $this->visit($point, $this->rep, '2027-03-01 09:00:00', ['next_action' => 'متابعة']);
        $this->visit($point, $other, '2027-03-05 09:00:00', ['next_action' => 'إرسال عينات']);
        $this->visit($point, $other, '2027-03-08 09:00:00', ['next_action' => 'مرفوضة', 'verification_status' => VisitVerification::Rejected]);

        $this->getJson(self::URL."/{$point->id}")->assertOk()
            ->assertJsonPath('data.visits_count', 2)
            ->assertJsonPath('data.last_visit_at', '2027-03-05T09:00:00Z')
            ->assertJsonPath('data.next_action', 'إرسال عينات')
            ->assertJsonPath('data.my_last_visit_at', null)
            ->assertJsonPath('data.location.accuracy_m', 10)
            ->assertJsonPath('data.flag_id', null)
            ->assertJsonPath('data.customer', null)
            ->assertJsonPath('data.reps.0.rep.name', 'ليلى')
            ->assertJsonPath('data.reps.0.visits_count', 1)
            ->assertJsonPath('data.reps.1.rep.id', $this->rep->id)
            ->assertJsonPath('data.reps.1.last_visit_at', '2027-03-01T09:00:00Z');

        $this->signIn($this->rep);
        $this->getJson(self::URL."/{$point->id}")->assertOk()->assertJsonPath('data.my_last_visit_at', '2027-03-01T09:00:00Z');
    }

    public function test_the_list_is_searched_and_filtered(): void
    {
        $specialty = ListEntry::factory()->create(['list_key' => ListKey::Specialties]);
        $amal = $this->point(['name' => 'صيدلية الأمل', 'lat' => 36.2, 'lng' => 37.1]);
        $clinic = $this->point(['name' => 'عيادة', 'specialty_id' => $specialty->id, 'governorate_id' => $this->homs->id, 'lat' => 34.7, 'lng' => 36.7, 'review_state' => VisitPointReviewState::Accepted]);
        $closed = $this->point(['name' => 'مغلقة', 'status' => VisitPointStatus::Disabled, 'disabled_reason' => VisitPointDisabledReason::Manual, 'lat' => 33.5, 'lng' => 36.3]);
        Customer::factory()->create(['governorate_id' => $this->aleppo->id, 'visit_point_id' => $amal->id]);

        $this->assertSame([$amal->id], $this->ids('?q=الامل'));
        $this->assertSame([$amal->id], $this->ids("?type_id={$amal->type_id}"));
        $this->assertSame([$clinic->id], $this->ids("?specialty_id={$specialty->id}"));
        $this->assertSame([$clinic->id], $this->ids("?governorate_id={$this->homs->id}"));
        $this->assertSame([$closed->id], $this->ids('?status=DISABLED'));
        $this->assertSame([$clinic->id], $this->ids('?review_state=ACCEPTED'));
        $this->assertSame([$amal->id], $this->ids('?has_customer=true'));
        $this->assertEqualsCanonicalizing([$clinic->id, $closed->id], $this->ids('?has_customer=false'));
        $this->assertEqualsCanonicalizing([$clinic->id, $closed->id], $this->ids('?not_customer=true'));
        $this->assertSame([$amal->id], $this->ids('?bbox=37,36,38,37'));
        $this->withoutContractFields('data.*.reps')->getJson(self::URL.'?bbox=35,33,38,37')->assertOk()->assertJsonPath('meta.per_page', 2000);
        $this->getJson(self::URL.'?bbox=1,2,3')->assertUnprocessable()->assertJsonValidationErrors(['bbox']);
    }

    public function test_the_list_asks_the_same_queries_however_long_it_is(): void
    {
        $count = function (): int {
            $this->signIn(User::query()->findOrFail($this->monitoring->id));
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->ids();

            return count(DB::getQueryLog());
        };
        $add = function (): void {
            $point = $this->point();
            $this->visit($point, $this->rep, '2027-03-01 09:00:00');
            Customer::factory()->create(['governorate_id' => $this->aleppo->id, 'visit_point_id' => $point->id]);
        };

        $add();
        // The first request also fills the cache of permissions.
        $count();
        $one = $count();
        $add();
        $add();

        $this->assertSame($one, $count());
    }

    public function test_a_point_is_edited_without_its_location(): void
    {
        $point = $this->point(['name' => 'الأمل']);
        $type = ListEntry::factory()->create(['list_key' => ListKey::VisitPointTypes]);
        $url = self::URL."/{$point->id}";
        $this->withoutContractFields('data.reps');

        $this->patchJson($url, ['name' => 'صيدلية الأمل', 'type_id' => $type->id, 'phone' => '+963933000111', 'lat' => 1])
            ->assertOk()
            ->assertJsonPath('data.name', 'صيدلية الأمل')
            ->assertJsonPath('data.type.id', $type->id)
            ->assertJsonPath('data.location.lat', $point->lat);
        $this->patchJson($url, ['phone' => null])->assertOk()->assertJsonPath('data.phone', null)->assertJsonPath('data.name', 'صيدلية الأمل');

        $this->assertSame(2, AuditLog::query()->where('action', AuditAction::VisitPointUpdate)->count());
    }

    public function test_the_edit_is_checked_and_a_disabled_point_is_not_edited(): void
    {
        $point = $this->point();
        $wrong = ListEntry::factory()->create(['list_key' => ListKey::Specialties]);

        $this->patchJson(self::URL."/{$point->id}", ['type_id' => $wrong->id, 'phone' => '12'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type_id', 'phone']);
        $this->patchJson(self::URL.'/999', ['name' => 'x'])->assertNotFound();

        $point->update(['status' => VisitPointStatus::Disabled]);
        $this->patchJson(self::URL."/{$point->id}", ['name' => 'x'])->assertConflict()->assertJsonPath('code', 'visit_point_disabled');
    }

    public function test_merging_moves_the_visits_and_the_customer_to_the_point_that_stays(): void
    {
        $keep = $this->point(['name' => 'الأمل']);
        $merge = $this->point(['name' => 'امل']);
        $earlier = $this->point(['status' => VisitPointStatus::Disabled, 'merged_into_id' => $merge->id]);
        $customer = Customer::factory()->create(['governorate_id' => $this->aleppo->id, 'visit_point_id' => $merge->id]);
        $this->visit($merge, $this->rep, '2027-03-01 09:00:00');

        $this->withoutContractFields('data.reps')
            ->postJson(self::URL.'/merge', ['keep_id' => $keep->id, 'merge_id' => $merge->id, 'note' => 'مكررة'])
            ->assertOk()
            ->assertJsonPath('data.id', $keep->id)
            ->assertJsonPath('data.visits_count', 1)
            ->assertJsonPath('data.customer.id', $customer->id);

        $merge->refresh();
        $this->assertSame(
            [VisitPointStatus::Disabled, VisitPointDisabledReason::Merged, $keep->id, 'مكررة'],
            [$merge->status, $merge->disabled_reason, $merge->merged_into_id, $merge->disabled_note],
        );
        $this->assertSame($keep->id, $earlier->refresh()->merged_into_id);
        $this->assertSame($keep->id, $customer->refresh()->visit_point_id);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::VisitPointMerge->value, 'entity_id' => $merge->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::CustomerUpdate->value, 'entity_id' => $customer->id]);
    }

    public function test_merging_closes_the_flags_about_the_two(): void
    {
        $keep = $this->point(['name' => 'الأمل']);
        $merge = $this->point(['name' => 'امل']);
        $about = fn (VisitPoint $point, FlagType $type, array $details = []): Flag => Flag::factory()->create(
            ['ref_type' => FlagRefType::VisitPoint, 'ref_id' => $point->id, 'type' => $type, 'details' => $details],
        );
        $twin = $about($keep, FlagType::DuplicatePoint, ['other_point_id' => $merge->id]);
        $new = $about($merge, FlagType::NewVisitPoint);
        $keptNew = $about($keep, FlagType::NewVisitPoint);
        $this->withoutContractFields('data.reps');

        $this->getJson(self::URL."/{$keep->id}")->assertOk()->assertJsonPath('data.flag_id', $twin->id);
        $this->postJson(self::URL.'/merge', ['keep_id' => $keep->id, 'merge_id' => $merge->id])
            ->assertOk()
            ->assertJsonPath('data.flag_id', $keptNew->id);

        $this->assertSame([FlagStatus::Confirmed, $this->monitoring->id], [$twin->refresh()->status, $twin->closed_by]);
        $this->assertSame([FlagStatus::AutoCleared, null], [$new->refresh()->status, $new->due_at]);
        $this->assertSame(FlagStatus::Open, $keptNew->refresh()->status);
    }

    public function test_two_points_with_customers_are_not_merged(): void
    {
        [$keep, $merge] = [$this->point(), $this->point()];
        Customer::factory()->create(['governorate_id' => $this->aleppo->id, 'visit_point_id' => $keep->id]);
        Customer::factory()->create(['governorate_id' => $this->aleppo->id, 'visit_point_id' => $merge->id]);

        $this->postJson(self::URL.'/merge', ['keep_id' => $keep->id, 'merge_id' => $merge->id])
            ->assertConflict()
            ->assertJsonPath('code', 'both_points_linked');

        $this->assertSame(VisitPointStatus::Active, $merge->refresh()->status);
    }

    public function test_only_two_points_that_can_be_one_are_merged(): void
    {
        $keep = $this->point();
        $elsewhere = $this->point(['governorate_id' => $this->homs->id]);
        $disabled = $this->point(['status' => VisitPointStatus::Disabled]);
        $merged = $this->point(['status' => VisitPointStatus::Disabled, 'merged_into_id' => $keep->id]);
        $refused = fn (int $keepId, int $mergeId, string $field) => $this->postJson(self::URL.'/merge', ['keep_id' => $keepId, 'merge_id' => $mergeId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $refused($keep->id, $keep->id, 'merge_id');
        $refused($keep->id, $elsewhere->id, 'merge_id');
        $refused($disabled->id, $keep->id, 'keep_id');
        $refused($keep->id, $merged->id, 'merge_id');
        $refused($keep->id, 999, 'merge_id');
    }

    public function test_points_outside_the_users_governorates_are_not_merged(): void
    {
        [$keep, $merge] = [$this->point(['governorate_id' => $this->homs->id]), $this->point(['governorate_id' => $this->homs->id])];
        $role = Role::create(['name' => 'local_monitor', 'label' => 'Local monitor', 'platform' => UserType::Web]);
        $role->givePermissionTo('visit_points.merge');
        $local = User::factory()->create();
        $local->syncRoles($role);
        $local->governorates()->attach($this->aleppo);
        $this->signIn($local);

        $this->postJson(self::URL.'/merge', ['keep_id' => $keep->id, 'merge_id' => $merge->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['keep_id']);

        $this->assertSame([VisitPointStatus::Active, VisitPointStatus::Active], [$keep->refresh()->status, $merge->refresh()->status]);
    }

    public function test_reactivating_needs_a_reason(): void
    {
        $point = $this->point(['status' => VisitPointStatus::Disabled]);

        $this->postJson(self::URL."/{$point->id}/reactivate")->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }

    public function test_reactivating_is_refused_for_a_merged_or_active_point(): void
    {
        $active = $this->point();
        $merged = $this->point(['status' => VisitPointStatus::Disabled, 'disabled_reason' => VisitPointDisabledReason::Merged, 'merged_into_id' => $active->id]);

        foreach ([[$active, 'ACTIVE'], [$merged, 'DISABLED']] as [$point, $status]) {
            $this->postJson(self::URL."/{$point->id}/reactivate", ['reason' => 'x'])
                ->assertConflict()
                ->assertJsonPath('code', 'invalid_status')
                ->assertJsonPath('current_status', $status);
        }
    }

    public function test_reactivating_brings_the_point_back_and_is_audited(): void
    {
        $point = $this->point([
            'status' => VisitPointStatus::Disabled,
            'disabled_reason' => VisitPointDisabledReason::Rejected,
            'disabled_note' => 'وهمية',
            'review_state' => VisitPointReviewState::Rejected,
        ]);

        $this->withoutContractFields('data.reps')->postJson(self::URL."/{$point->id}/reactivate", ['reason' => 'تبين أنها موجودة'])
            ->assertOk()
            ->assertJsonPath('data.status', 'ACTIVE')
            ->assertJsonPath('data.review_state', 'ACCEPTED')
            ->assertJsonPath('data.disabled_reason', null)
            ->assertJsonPath('data.disabled_note', null);

        $audit = AuditLog::query()->where('action', AuditAction::VisitPointReactivate)->sole();
        $this->assertSame('تبين أنها موجودة', $audit->after['reason']);
        $this->assertSame(['وهمية', 'REJECTED'], [$audit->before['disabled_note'], $audit->before['disabled_reason']]);
    }

    public function test_every_visit_of_a_point_is_rejected(): void
    {
        $point = $this->point();
        $visit = $this->visit($point, $this->rep, '2027-03-01 09:00:00');
        $this->visit($point, $this->rep, '2027-03-02 09:00:00', ['verification_status' => VisitVerification::Confirmed]);
        $this->visit($point, $this->rep, '2027-03-03 09:00:00', ['verification_status' => VisitVerification::Rejected]);

        $this->postJson(self::URL."/{$point->id}/reject-visits", ['reason' => 'جهة وهمية'])
            ->assertOk()
            ->assertExactJson(['rejected_count' => 2]);

        $visit->refresh();
        $this->assertSame([VisitVerification::Rejected, $this->monitoring->id, 'جهة وهمية'], [$visit->verification_status, $visit->decided_by, $visit->decision_reason]);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::VisitPointRejectVisits->value, 'entity_id' => $point->id]);
        // The point itself stays.
        $this->assertSame(VisitPointStatus::Active, $point->refresh()->status);
    }

    public function test_the_visits_of_several_points_are_rejected_at_once(): void
    {
        [$first, $second] = [$this->point(), $this->point()];
        $this->visit($first, $this->rep, '2027-03-01 09:00:00');

        $this->postJson(self::URL.'/reject-visits', ['visit_point_ids' => [$second->id, $first->id], 'reason' => 'x'])
            ->assertOk()
            ->assertJsonPath('data', [['visit_point_id' => $second->id, 'rejected_count' => 0], ['visit_point_id' => $first->id, 'rejected_count' => 1]]);
    }

    public function test_the_bulk_rejection_confirms_the_open_flags_of_the_rejected_visits(): void
    {
        $point = $this->point();
        $flagged = $this->visit($point, $this->rep, '2027-03-01 09:00:00', ['verification_status' => VisitVerification::Flagged]);
        $confirmed = $this->visit($point, $this->rep, '2027-03-02 09:00:00', ['verification_status' => VisitVerification::Confirmed]);
        $open = Flag::factory()->create(['ref_id' => $flagged->id, 'subject_user_id' => $this->rep->id]);
        $cleared = Flag::factory()->create(['ref_id' => $confirmed->id, 'subject_user_id' => $this->rep->id, 'status' => FlagStatus::Cleared]);

        $this->postJson(self::URL."/{$point->id}/reject-visits", ['reason' => 'جهة وهمية'])->assertOk();

        $this->assertSame([FlagStatus::Confirmed, $this->monitoring->id, 'جهة وهمية'], [$open->refresh()->status, $open->closed_by, $open->note]);
        $this->assertSame(FlagStatus::Cleared, $cleared->refresh()->status);
    }

    public function test_the_bulk_rejection_is_checked_and_rejects_nothing_when_one_point_is_unknown(): void
    {
        $point = $this->point();
        $visit = $this->visit($point, $this->rep, '2027-03-01 09:00:00');

        $this->postJson(self::URL.'/reject-visits', ['visit_point_ids' => [$point->id, 999], 'reason' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['visit_point_ids.1']);
        $this->postJson(self::URL.'/reject-visits', ['visit_point_ids' => range(1, 101), 'reason' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['visit_point_ids']);

        $this->assertSame(VisitVerification::Ok, $visit->refresh()->verification_status);
    }

    public function test_a_customers_page_shows_when_its_point_was_last_visited(): void
    {
        $point = $this->point();
        $customer = Customer::factory()->create(['governorate_id' => $this->aleppo->id, 'visit_point_id' => $point->id]);
        $this->visit($point, $this->rep, '2027-03-04 09:00:00');
        $this->signIn(User::factory()->withRole(SystemRole::SalesManager)->create());

        $this->getJson("/api/v1/customers/{$customer->id}")->assertOk()->assertJsonPath('data.visit_point.last_visit_at', '2027-03-04T09:00:00Z');
    }

    /**
     * @return list<int>
     */
    private function ids(string $query = ''): array
    {
        return array_column($this->withoutContractFields('data.*.reps')->getJson(self::URL.$query)->assertOk()->json('data'), 'id');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function point(array $attributes = []): VisitPoint
    {
        return VisitPoint::factory()->create(['governorate_id' => $this->aleppo->id, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function visit(VisitPoint $point, User $rep, string $at, array $attributes = []): Visit
    {
        return Visit::factory()->create(['visit_point_id' => $point->id, 'rep_id' => $rep->id, 'started_at' => $at, ...$attributes]);
    }
}
