<?php

namespace Tests\Feature\Http\Controllers\Scoring;

use App\Enums\CloseSource;
use App\Enums\DeliveryStatus;
use App\Enums\Department;
use App\Enums\DeptRequestStatus;
use App\Enums\DisputeStatus;
use App\Enums\FlagStatus;
use App\Enums\LeaveStatus;
use App\Enums\LegalDocumentVersionKind;
use App\Enums\RatingScale;
use App\Enums\Responsibility;
use App\Enums\ReturnStatus;
use App\Enums\SecurityEventKind;
use App\Enums\StockCountStatus;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Enums\TaskStatus;
use App\Models\Agent;
use App\Models\AttendanceSession;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\DailyReport;
use App\Models\DamageReport;
use App\Models\DamageReportLine;
use App\Models\Delivery;
use App\Models\DepartmentRequest;
use App\Models\DeviceChangeRequest;
use App\Models\Dispute;
use App\Models\Flag;
use App\Models\Governorate;
use App\Models\Leave;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\Location;
use App\Models\ManualRating;
use App\Models\SecurityEvent;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockMovement;
use App\Models\Task;
use App\Models\TaskSubmission;
use App\Models\User;
use App\Models\VisitPoint;
use Illuminate\Support\Facades\DB;

/**
 * Each role's indicators, with figures worked out by hand.
 */
class IndicatorsTest extends ScoringTestCase
{
    public function test_a_representatives(): void
    {
        // Six work days left: the 26th is a Friday. On leave on one of them.
        $rep = $this->person(SystemRole::Rep, 'سامر', ['created_at' => '2027-02-21 12:00:00']);
        Leave::factory()->create(['user_id' => $rep->id, 'from_date' => '2027-02-28', 'to_date' => '2027-02-28', 'status' => LeaveStatus::Approved]);
        $other = $this->person(SystemRole::Rep, 'هدى', ['created_at' => '2027-02-27 12:00:00']);
        $days = [
            $this->workedDay($rep, '2027-02-22'),
            $this->workedDay($rep, '2027-02-23'),
            $this->workedDay($rep, '2027-02-24', 4),
            $this->workedDay($rep, '2027-02-25', 9, ['close_source' => CloseSource::Auto]),
        ];
        // The first in time and the second a moment late, by Damascus' midnight.
        $this->report($days[0], ['submitted_at_device' => '2027-02-22 20:59:59', 'rating_score' => RatingScale::VeryGood, 'rated_at' => now()]);
        $this->report($days[1], ['submitted_at_device' => '2027-02-23 21:00:00', 'rating_score' => RatingScale::Good, 'rated_at' => now()]);
        $this->report($days[2], ['submitted_at_device' => '2027-02-24 15:00:00']);
        $this->visits($rep, 6);
        $this->visits($rep, 1, ['verification_status' => 'CONFIRMED']);
        $this->visits($rep, 1, ['verification_status' => 'FLAGGED']);
        $this->visits($rep, 1, ['verification_status' => 'REJECTED']);
        $this->visits($rep, 1, ['ended_at' => null]);
        // March in Damascus.
        $this->visits($rep, 1, ['started_at' => '2027-02-28 21:00:00']);
        $this->visits($other, 10);

        $this->assertIndicators([
            'confirmed_visits' => [7, 21],
            'planned_visits' => [35, 7],
            'attendance' => [40, 8],
            'supervisor_rating' => [70, 14],
            'reports_on_time' => [40, 4],
        ], $rep);
        $this->assertEquals(54, $this->score($rep)['total']);

        // No plan and no rating: 30 of the 60 that could be measured.
        $this->assertIndicators([
            'confirmed_visits' => [10, 30],
            'planned_visits' => null,
            'attendance' => [0, 0],
            'supervisor_rating' => null,
            'reports_on_time' => [0, 0],
        ], $other);
        $this->assertEquals(50, $this->score($other)['total']);
    }

    public function test_a_representative_on_leave_all_month_is_not_measured(): void
    {
        $rep = $this->person(SystemRole::Rep, 'سامر');
        Leave::factory()->create(['user_id' => $rep->id, 'from_date' => '2027-02-01', 'to_date' => '2027-02-28', 'status' => LeaveStatus::Approved]);
        $this->visits($this->person(SystemRole::Rep, 'هدى'), 3);

        $score = $this->score($rep);

        $this->assertNull($score['total']);
        $this->assertNull($score['rank']);
        $this->assertSame([null], array_unique(array_column($score['kpis'], 'score')));
    }

    public function test_a_supervisors_and_the_scientific_managers(): void
    {
        [$governorate, $elsewhere] = Governorate::factory()->count(2)->create();
        $supervisor = $this->person(SystemRole::Supervisor, 'مازن');
        $supervisor->governorates()->attach($governorate);
        $reps = [];

        foreach (['سامر' => $governorate, 'هدى' => $governorate, 'رامي' => $elsewhere] as $name => $covers) {
            $reps[] = $rep = $this->person(SystemRole::Rep, $name, ['created_at' => '2027-02-27 12:00:00']);
            $rep->governorates()->attach($covers);
        }

        $points = VisitPoint::factory()->count(4)->create(['governorate_id' => $governorate->id, 'created_at' => '2027-01-20 09:00:00']);
        VisitPoint::factory()->create(['governorate_id' => $governorate->id, 'created_at' => '2027-01-20 09:00:00', 'status' => 'DISABLED']);
        // Added when the month was over.
        VisitPoint::factory()->create(['governorate_id' => $governorate->id, 'created_at' => '2027-02-28 21:00:00']);
        // Absent on their one day, so half of what the visits earn: 25, 50 and 50.
        $this->visits($reps[0], 5, ['visit_point_id' => $points[0]->id]);
        $this->visits($reps[1], 10, ['visit_point_id' => $points[1]->id]);
        $this->visits($reps[2], 10);
        $this->visits($reps[0], 1, ['visit_point_id' => $points[2]->id, 'verification_status' => 'REJECTED']);
        $this->visits($reps[2], 1, ['verification_status' => 'REJECTED']);
        // On a Friday, which is no work day of theirs.
        $friday = fn (User $rep): AttendanceSession => $this->workedDay($rep, '2027-02-26', 8, ['planned_visits' => 0]);
        $this->report($friday($reps[0]), ['received_at' => '2027-02-26 15:00:00', 'rated_at' => now(), 'rated_within_work_hours' => true]);
        $this->report($friday($reps[0]), ['received_at' => '2027-02-26 15:00:00', 'rated_at' => now(), 'rated_within_work_hours' => false]);
        $this->report($friday($reps[1]), ['received_at' => '2027-02-26 15:00:00']);
        // There is still time to rate this one, and the last is another supervisor's.
        $this->report($friday($reps[1]), ['received_at' => now()]);
        $this->report($friday($reps[2]), ['received_at' => '2027-02-26 15:00:00']);
        $this->tasks($supervisor, 1, 2);

        $this->assertIndicators([
            'reps_performance' => [37.5, 13.13],
            'daily_reports_review' => [33.33, 8.33],
            'governorates_coverage' => [50, 7.5],
            'reps_visit_quality' => [93.75, 9.38],
            'tasks_on_time' => [50, 5],
            'reports_on_time' => null,
        ], $supervisor);

        $this->assertIndicators([
            'all_reps_performance' => [41.67, 6.25],
            'visit_plan' => null,
            'target_categories' => null,
            'product_plan' => null,
        ], $this->person(SystemRole::ScientificManager, 'لينا'));
    }

    public function test_an_agents_and_the_sales_managers(): void
    {
        $agent = Agent::factory()->create();
        $user = $this->person(SystemRole::Agent, 'نبيل', ['agent_id' => $agent->id]);
        $manager = $this->person(SystemRole::SalesManager, 'سعاد');
        $idle = $this->person(SystemRole::Agent, 'فادي', ['agent_id' => Agent::factory()->create()->id]);
        [$twice, $before, $new] = Customer::factory()->for($agent)->count(4)->create(['created_at' => '2027-01-20 09:00:00']);
        $before->forceFill(['first_delivery_at' => '2027-01-25 09:00:00'])->save();
        $new->forceFill(['first_delivery_at' => '2027-02-10 09:00:00'])->save();
        $twice->forceFill(['first_delivery_at' => '2027-02-10 09:00:00'])->save();
        // Collected on the last moment of the day it was due, and one later.
        $this->delivery(['customer_id' => $twice->id, 'expected_payment_date' => '2027-02-15', 'status' => DeliveryStatus::Paid, 'collected_at' => '2027-02-15 20:59:59']);
        $this->delivery(['customer_id' => $twice->id, 'expected_payment_date' => '2027-02-15', 'status' => DeliveryStatus::Paid, 'collected_at' => '2027-02-15 21:00:00']);
        $this->delivery(['customer_id' => $before->id, 'expected_payment_date' => '2027-02-28', 'estimated_value' => '200.00']);
        $this->delivery(['customer_id' => $new->id, 'expected_payment_date' => '2027-03-01']);
        $this->delivery(['customer_id' => $new->id, 'expected_payment_date' => '2027-02-20', 'status' => DeliveryStatus::Cancelled]);

        $this->assertIndicators([
            'sales_target' => null,
            'payments_on_time' => [33.33, 10],
            'active_customers' => [75, 11.25],
            'repeat_orders' => [66.67, 10],
        ], $user);
        $this->assertEquals(52.08, $this->score($user)['total']);
        $this->assertNull($this->score($idle)['total']);

        $this->assertIndicators([
            'sales' => null,
            'collection' => [50, 12.5],
            'new_customers' => null,
            'repeat_orders' => [66.67, 6.67],
            'commitment' => null,
        ], $manager);
        $this->tasks($manager, 1, 4);
        $this->assertIndicators(['commitment' => [25, 1.25]], $manager);
    }

    public function test_what_is_due_later_in_the_current_month_counts_for_nobody_yet(): void
    {
        $agent = Agent::factory()->create();
        $user = $this->person(SystemRole::Agent, 'نبيل', ['agent_id' => $agent->id]);
        $customer = Customer::factory()->for($agent)->create();
        // Today is not over.
        Delivery::factory()->create(['customer_id' => $customer->id, 'expected_payment_date' => '2027-03-10']);
        $worker = $this->person(SystemRole::WarehouseWorker, 'باسم');
        $this->tasks($worker, 0, 1, '2027-03-25 09:00:00');
        $it = $this->person(SystemRole::It, 'جاد');
        DeviceChangeRequest::factory()->create();

        $this->assertIndicators(['payments_on_time' => null], $user, '2027-03');
        $this->assertIndicators(['tasks_on_time' => null, 'operations_accuracy' => null], $worker, '2027-03');
        $this->assertIndicators(['device_requests' => null, 'security_events' => null], $it, '2027-03');

        Delivery::factory()->create(['customer_id' => $customer->id, 'expected_payment_date' => '2027-03-09']);
        $this->assertIndicators(['payments_on_time' => [0, 0]], $user, '2027-03');
    }

    public function test_logistics(): void
    {
        [$warehouse, $second] = Location::factory()->count(2)->create();
        $agentStock = Agent::factory()->create()->location()->sole();
        $expiring = Batch::factory()->create(['expiry_date' => '2027-02-15']);
        $fresh = Batch::factory()->create();
        // 60 when the month began and 140 since: 200.
        $this->move($expiring, 60, null, $warehouse, '2027-01-20 09:00:00');
        $this->move($fresh, 140, null, $warehouse, '2027-02-03 09:00:00');
        $mistake = $this->move($fresh, 50, null, $warehouse, '2027-02-04 09:00:00');
        $this->move($fresh, 50, $warehouse, null, '2027-02-04 10:00:00', ['kind' => StockMovementKind::Reversal, 'reverses_id' => $mistake->id]);
        $this->move($fresh, 30, $warehouse, $second, '2027-02-05 09:00:00', ['kind' => StockMovementKind::Transfer]);
        // 20 were left when it expired.
        $this->move($expiring, 40, $warehouse, $agentStock, '2027-02-10 09:00:00', ['kind' => StockMovementKind::Transfer]);
        $this->move($expiring, 5, $warehouse, null, '2027-02-16 09:00:00', ['kind' => StockMovementKind::Damage]);

        $this->approvedCount($warehouse, [[100, 90, false], [100, 110, false], [100, 0, true]]);
        $this->approvedCount($agentStock, [[100, 0, false]]);
        $this->damage($warehouse, 10, Responsibility::Warehouse);
        $this->damage($agentStock, 5, Responsibility::Agent);

        foreach (['2027-02-01' => 0, '2027-02-02' => 3, '2027-02-03' => 0, '2027-02-28' => 0, '2027-03-01' => 9] as $date => $items) {
            DB::table('low_stock_days')->insert(['date' => $date, 'items_count' => $items]);
        }

        $this->assertIndicators([
            'count_accuracy' => [90, 27],
            'items_availability' => [75, 15],
            'warehouse_damage' => [95, 14.25],
            'expired_in_warehouse' => [90, 13.5],
        ], $this->person(SystemRole::Logistics, 'آدم'));
    }

    public function test_a_warehouse_workers(): void
    {
        $worker = $this->person(SystemRole::WarehouseWorker, 'باسم');
        $count = StockCount::factory()->create();
        StockCountLine::factory()->count(3)->create(['stock_count_id' => $count->id, 'counted_by' => $worker->id, 'counted_at' => '2027-02-10 09:00:00']);
        StockCountLine::factory()->create(['stock_count_id' => $count->id, 'counted_by' => $worker->id, 'counted_at' => '2027-02-10 09:00:00', 'superseded' => true]);
        StockCountLine::factory()->create(['stock_count_id' => $count->id, 'counted_at' => '2027-02-10 09:00:00', 'superseded' => true]);
        $this->tasks($worker, 1, 2);

        $this->assertIndicators(['operations_accuracy' => [75, 30], 'tasks_on_time' => [50, 30]], $worker);
        $this->assertEquals(60, $this->score($worker)['total']);
    }

    public function test_a_task_waiting_for_review_counts_neither_way(): void
    {
        $worker = $this->person(SystemRole::WarehouseWorker, 'باسم');
        $waiting = Task::factory()->create(['assignee_id' => $worker->id, 'due_at' => '2027-02-15 09:00:00', 'status' => TaskStatus::Submitted]);
        TaskSubmission::factory()->for($waiting)->create(['submitted_at' => '2027-02-14 09:00:00']);

        $this->assertIndicators(['tasks_on_time' => null], $worker);

        $this->tasks($worker, 1, 2);
        $this->assertIndicators(['tasks_on_time' => [50, 30]], $worker);
    }

    public function test_monitorings(): void
    {
        $handler = $this->person(SystemRole::Monitoring, 'نور');
        [$improved, $same, $cleared] = [$this->person(SystemRole::Rep, 'سامر'), $this->person(SystemRole::Rep, 'هدى'), $this->person(SystemRole::Rep, 'رامي')];
        $flag = fn (User $about, FlagStatus $status, string $raised, ?string $closed = null, array $more = []): Flag => Flag::factory()->create([
            'subject_user_id' => $about->id, 'status' => $status, 'created_at' => $raised, 'due_at' => '2027-02-20 09:00:00',
            'closed_at' => $closed, 'closed_by' => $closed === null ? null : $handler->id, ...$more,
        ]);
        $flag($improved, FlagStatus::Confirmed, '2027-01-20 09:00:00');
        $flag($improved, FlagStatus::Confirmed, '2027-01-21 09:00:00');
        $flag($same, FlagStatus::Escalated, '2027-01-22 09:00:00');
        $flag($cleared, FlagStatus::Cleared, '2027-01-22 09:00:00');
        // 72 work hours and, over a Friday, 168.
        $flag($improved, FlagStatus::Confirmed, '2027-02-01 06:00:00', '2027-02-04 06:00:00');
        $flag($same, FlagStatus::Escalated, '2027-02-01 06:00:00', '2027-02-09 06:00:00');
        $flag($cleared, FlagStatus::Open, '2027-02-02 06:00:00');
        $flag($cleared, FlagStatus::Open, '2027-02-28 06:00:00', more: ['due_at' => '2027-03-20 09:00:00']);
        $flag($cleared, FlagStatus::AutoCleared, '2027-02-02 06:00:00', more: ['closed_at' => '2027-02-03 06:00:00']);

        $this->assertIndicators([
            'flag_handling_speed' => [120, 15],
            'flag_closing_rate' => [66.67, 16.67],
            'fewer_repeated_errors' => [50, 7.5],
            'manual_rating' => null,
        ], $handler);
    }

    public function test_its_and_the_executives_rating(): void
    {
        $it = $this->person(SystemRole::It, 'جاد');
        $request = fn (?string $decidedAt) => DeviceChangeRequest::factory()->create(['created_at' => '2027-02-01 06:00:00', 'decided_at' => $decidedAt]);
        $request('2027-02-02 06:00:00');
        $request('2027-02-02 06:00:01');
        $request(null);
        // The Friday between does not count.
        SecurityEvent::factory()->create(['occurred_at' => '2027-02-11 06:00:00', 'handled_at' => '2027-02-13 06:00:00']);
        SecurityEvent::factory()->create(['occurred_at' => '2027-02-11 06:00:00']);
        SecurityEvent::factory()->create(['occurred_at' => '2027-02-11 06:00:00', 'handled_at' => '2027-02-11 06:00:00', 'kind' => SecurityEventKind::BlockedAttempt]);
        ManualRating::factory()->create(['user_id' => $it->id, 'month' => self::MONTH, 'score' => RatingScale::Good]);

        $this->assertIndicators(['device_requests' => [33.33, 10], 'security_events' => [50, 10], 'manual_rating' => [60, 12]], $it);
    }

    public function test_legals_answers(): void
    {
        $head = $this->person(SystemRole::Legal, 'رنا', ['department' => Department::Legal, 'is_department_head' => true]);
        $employee = $this->person(SystemRole::Legal, 'ليلى', ['department' => Department::Legal]);
        $this->tasks($head, onTime: 1, due: 2);
        $this->tasks($employee, onTime: 1, due: 2);
        $request = fn (?string $dueDate, ?string $completedAt, DeptRequestStatus $status = DeptRequestStatus::Done, Department $to = Department::Legal) => DepartmentRequest::factory()->create([
            'to_department' => $to, 'due_date' => $dueDate, 'completed_at' => $completedAt, 'status' => $status,
        ]);
        // The last moment of its day in Damascus, and the one after it.
        $request('2027-02-10', '2027-02-10 20:59:59');
        $request('2027-02-10', '2027-02-10 21:00:00');
        $request('2027-02-28', null, DeptRequestStatus::Open);
        // Of another month, without a day, refused, and another department's.
        $request('2027-03-01', '2027-02-20 09:00:00');
        $request('2027-01-31', null, DeptRequestStatus::Open);
        $request(null, '2027-02-20 09:00:00');
        $request('2027-02-10', null, DeptRequestStatus::Rejected);
        $request('2027-02-10', '2027-02-10 09:00:00', DeptRequestStatus::Done, Department::It);

        $this->assertSame(40.0, (float) $this->rawValue('response_speed', $head));
        $this->assertSame(50.0, (float) $this->rawValue('response_speed', $employee));
    }

    public function test_legals_disputes(): void
    {
        $legal = $this->person(SystemRole::Legal, 'رنا');
        $dispute = fn (string $createdAt, array $state = []) => Dispute::factory()->create(['created_at' => $createdAt, ...$state]);
        $waited = fn (string $recommendedAt, ?string $decidedAt): array => ['recommended_at' => $recommendedAt, 'decided_at' => $decidedAt, 'status' => DisputeStatus::Stage7];

        // Closed in the month: an old one, and one opened in it.
        $dispute('2026-12-01 09:00:00', ['closed_at' => '2027-02-05 09:00:00']);
        $dispute('2027-02-03 09:00:00', ['closed_at' => '2027-02-20 09:00:00', ...$waited('2027-02-10 09:00:00', '2027-02-11 09:00:00')]);
        // Still open at its end: one closed later, one decided in time, and one recommended later.
        $dispute('2027-01-20 09:00:00', ['closed_at' => '2027-03-02 09:00:00']);
        $dispute('2027-02-03 09:00:00', $waited('2027-02-10 09:00:00', '2027-02-28 09:00:00'));
        $dispute('2027-02-03 09:00:00', $waited('2027-03-02 09:00:00', null));
        // Not counted: over before it, opened after it, and waiting for the executive at its end.
        $dispute('2027-01-01 09:00:00', ['closed_at' => '2027-01-31 09:00:00']);
        $dispute('2027-03-01 09:00:00');
        $dispute('2027-02-03 09:00:00', $waited('2027-02-10 09:00:00', null));
        $dispute('2027-02-03 09:00:00', $waited('2027-02-10 09:00:00', '2027-03-01 09:00:00'));

        $this->assertSame(40.0, (float) $this->rawValue('dispute_handling', $legal));
        // In December the old one was the only one, and nothing was closed.
        $this->assertSame(0.0, (float) $this->rawValue('dispute_handling', $this->person(SystemRole::Legal, 'هدى', ['created_at' => '2026-11-01 09:00:00']), '2026-12'));
    }

    public function test_legals_renewals(): void
    {
        $legal = $this->person(SystemRole::Legal, 'رنا');
        $document = fn (string $lastDay, array $state = []): LegalDocument => LegalDocument::factory()->create(['expires_on' => $lastDay, 'created_at' => '2026-02-01 09:00:00', ...$state]);
        $renew = fn (LegalDocument $document, string $at, string $until, int $version = 2, LegalDocumentVersionKind $kind = LegalDocumentVersionKind::Renewal) => LegalDocumentVersion::factory()->create([
            'legal_document_id' => $document->id, 'version' => $version, 'kind' => $kind, 'expires_on' => $until, 'created_at' => $at,
        ]);

        // Renewed long before, and at the last moment of its last day.
        $renew($document('2027-02-28'), '2026-12-01 09:00:00', '2028-02-28');
        $renew($document('2027-02-10'), '2027-02-10 20:59:59', '2028-02-10');
        // A moment late, amended alone, and never touched.
        $renew($document('2027-02-10'), '2027-02-10 21:00:00', '2028-02-10');
        $renew($document('2027-02-10'), '2027-02-05 09:00:00', '2027-02-10', kind: LegalDocumentVersionKind::Amendment);
        $document('2027-02-01');
        // Not counted: left on purpose, entered when it was over, and of other months.
        $document('2027-02-10', ['intentionally_expired_at' => '2027-02-10 09:00:00', 'intentional_expiry_reason' => 'x']);
        $document('2027-02-10', ['created_at' => '2027-02-11 09:00:00']);
        $document('2027-01-31');
        $document('2027-03-01');

        $this->assertSame(40.0, (float) $this->rawValue('document_renewal', $legal));
        // Today is the 10th of March: what is due today may be renewed yet.
        $document('2027-03-10');
        $this->assertSame(0.0, (float) $this->rawValue('document_renewal', $legal, '2027-03'));
        $renew($document('2027-03-09'), '2027-03-08 09:00:00', '2028-03-09');
        $this->assertSame(50.0, (float) $this->rawValue('document_renewal', $legal, '2027-03'));
    }

    public function test_a_month_without_disputes_or_requests_is_not_measured(): void
    {
        $this->assertIndicators(['document_renewal' => null, 'response_speed' => null, 'dispute_handling' => null], $this->person(SystemRole::Legal, 'رنا'));
    }

    private function rawValue(string $kpi, User $user, string $month = self::MONTH): int|float|null
    {
        return array_column($this->score($user, $month)['kpis'], 'raw_value', 'key')[$kpi];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function report(AttendanceSession $session, array $attributes): void
    {
        DailyReport::factory()->create(['attendance_session_id' => $session->id, 'submitted_at_device' => $session->ended_at, 'received_at' => $session->ended_at, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function move(Batch $batch, int $quantity, ?Location $from, ?Location $to, string $at, array $attributes = []): StockMovement
    {
        return StockMovement::query()->create([
            'batch_id' => $batch->id, 'quantity' => $quantity, 'from_location_id' => $from?->id, 'to_location_id' => $to?->id,
            'kind' => StockMovementKind::Receipt, 'ref_type' => StockMovementRefType::StockReceipt, 'ref_id' => 1,
            'user_id' => $this->executive->id, 'occurred_at' => $at, 'received_at' => $at, ...$attributes,
        ]);
    }

    /**
     * @param  list<array{0: int, 1: int, 2: bool}>  $lines  Expected, counted, and whether it was counted again.
     */
    private function approvedCount(Location $location, array $lines): void
    {
        $count = StockCount::factory()->create(['location_id' => $location->id, 'status' => StockCountStatus::Approved, 'approved_at' => '2027-02-20 09:00:00']);

        foreach ($lines as [$expected, $actual, $superseded]) {
            StockCountLine::factory()->create(['stock_count_id' => $count->id, 'expected_qty' => $expected, 'actual_qty' => $actual, 'superseded' => $superseded]);
        }
    }

    private function damage(Location $location, int $quantity, Responsibility $responsibility): void
    {
        $report = DamageReport::factory()->create(['location_id' => $location->id, 'status' => ReturnStatus::Damaged, 'responsibility' => $responsibility, 'decided_at' => '2027-02-20 09:00:00']);
        DamageReportLine::factory()->create(['damage_report_id' => $report->id, 'quantity' => $quantity]);
    }
}
