<?php

namespace Tests\Feature\Jobs;

use App\Alerts\PeriodicReportDueAlert;
use App\Enums\Department;
use App\Enums\NotificationType;
use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Enums\SystemRole;
use App\Jobs\PreparePeriodicReports;
use App\Jobs\SendScheduledAlert;
use App\Models\Holiday;
use App\Models\PeriodicReport;
use App\Notifications\UserNotification;
use App\Support\Holidays;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Http\Controllers\PeriodicReports\PeriodicReportTestCase;

/**
 * The drafts of the mandatory reports, and their deadlines.
 */
class PreparePeriodicReportsTest extends PeriodicReportTestCase
{
    public function test_each_department_with_a_head_gets_a_first_draft_that_does_not_count(): void
    {
        $this->prepare();
        $this->prepare();

        $reports = PeriodicReport::query()->orderBy('department')->get();
        $this->assertSame([Department::Monitoring, Department::Sales, Department::ScientificOffice], $reports->pluck('department')->all());

        foreach ($reports as $report) {
            $this->assertSame([ReportKind::Monthly, '2027-02-01', '2027-02-28', false], [$report->kind, $report->period_start->toDateString(), $report->period_end->toDateString(), $report->counts_in_scores]);
            // Its third work day from today: the 12th is a Friday.
            $this->assertSame('2027-03-13 20:59:59', $report->deadline_at?->toDateTimeString());
        }

        Notification::assertSentTo($this->salesManager, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::PeriodicReportDue);
        Notification::assertCount(3);
    }

    public function test_a_report_is_due_three_work_days_after_its_month(): void
    {
        $this->prepare();
        Holiday::factory()->create(['date' => '2027-04-01']);
        app(Holidays::class)->forget();

        // Still March in Damascus.
        $this->travelTo('2027-03-31 20:59:59');
        $this->prepare();
        $this->assertDatabaseCount('periodic_reports', 3);

        $this->travelTo('2027-03-31 21:40:00');
        $this->prepare();
        $march = $this->ofSales(ReportKind::Monthly, '2027-03-01');
        // The holiday, and the Friday after it, are not work days.
        $this->assertSame('2027-04-05 20:59:59', $march->deadline_at?->toDateTimeString());
        $this->assertTrue($march->counts_in_scores);
        // February was not theirs to count, but March is.
        $this->assertSame('2027-03-31', $this->ofSales(ReportKind::Quarterly, '2027-01-01')->period_end->toDateString());
        $this->assertDatabaseMissing('periodic_reports', ['kind' => ReportKind::Annual]);
    }

    public function test_the_last_second_of_the_deadline_is_in_time(): void
    {
        $this->prepare();
        $report = $this->ofSales(ReportKind::Monthly, '2027-02-01');

        $this->travelTo('2027-03-13 20:59:59');
        $this->signIn($this->salesManager);
        $this->getJson(self::REPORTS."/{$report->id}")->assertJsonPath('data.is_overdue', false);
        $this->travelTo('2027-03-13 21:00:00');
        $this->getJson(self::REPORTS."/{$report->id}")->assertJsonPath('data.is_overdue', true);
    }

    public function test_a_supervisor_reports_of_the_months_they_were_here(): void
    {
        $supervisor = $this->supervisor();
        $this->person(SystemRole::Supervisor, 'جديد', ['department' => Department::ScientificOffice, 'created_at' => '2027-03-02 09:00:00']);
        $this->person(SystemRole::Supervisor, 'معطّل', ['department' => Department::ScientificOffice, 'deactivated_at' => now()]);
        $this->prepare();

        $report = PeriodicReport::query()->whereNotNull('supervisor_id')->sole();
        $this->assertSame([$supervisor->id, $supervisor->id], [$report->supervisor_id, $report->author_id]);
        $this->assertTrue($report->counts_in_scores);

        // Still theirs in another department, and only once.
        $supervisor->update(['department' => Department::Sales]);
        $this->prepare();
        $this->assertSame(1, PeriodicReport::query()->where('supervisor_id', $supervisor->id)->count());
    }

    public function test_a_new_head_does_not_report_of_a_month_before_their_account(): void
    {
        $this->prepare();
        $this->salesManager->update(['is_department_head' => false]);
        $this->travelTo('2027-04-01 09:00:00');
        $this->prepare();
        $this->travelTo('2027-04-05 09:00:00');
        $this->person(SystemRole::SalesManager, 'رئيس جديد', ['department' => Department::Sales, 'is_department_head' => true, 'created_at' => now()]);
        $this->prepare();

        $this->assertSame(['2027-02-01'], PeriodicReport::query()->where('department', Department::Sales)->get()->map(fn (PeriodicReport $report): string => $report->period_start->toDateString())->all());
    }

    public function test_an_unfinished_report_goes_to_the_new_head(): void
    {
        $this->prepare();
        $unsent = $this->ofSales(ReportKind::Monthly, '2027-02-01');
        $this->write($unsent, ['cooperation' => 'جيد'])->assertOk();
        $returned = $this->ofScience();
        $returned->update(['status' => ReportStatus::Returned, 'first_submitted_at' => now()]);

        $this->travelTo('2027-03-17 21:40:00');
        $newHeads = [];

        foreach ([[$this->salesManager, SystemRole::SalesManager], [$this->scientificManager, SystemRole::ScientificManager]] as [$old, $role]) {
            $old->update(['is_department_head' => false]);
            $newHeads[] = $this->person($role, 'رئيس جديد', ['department' => $old->department, 'is_department_head' => true]);
        }

        $this->prepare();
        // From the 18th, without the 19th.
        $this->assertSame([$newHeads[0]->id, '2027-03-21 20:59:59', 'جيد'], [$unsent->refresh()->author_id, $unsent->deadline_at?->toDateTimeString(), $unsent->content['cooperation'] ?? null]);
        $this->assertSame([$newHeads[1]->id, '2027-03-13 20:59:59'], [$returned->refresh()->author_id, $returned->deadline_at?->toDateTimeString()]);
        $this->signIn($this->salesManager);
        $this->getJson(self::REPORTS."/{$unsent->id}")->assertNotFound();
    }

    public function test_the_author_is_reminded_a_work_day_before(): void
    {
        $this->prepare();
        $this->ofScience()->update(['status' => ReportStatus::Submitted]);
        Notification::fake();
        $this->remind();
        Notification::assertNothingSent();

        $this->travelTo('2027-03-11 21:30:00');
        $this->remind();
        $this->remind();
        Notification::assertSentToTimes($this->salesManager, UserNotification::class, 1);
        Notification::assertNotSentTo($this->scientificManager, UserNotification::class);
    }

    private function prepare(): void
    {
        app()->call([new PreparePeriodicReports, 'handle']);
    }

    private function remind(): void
    {
        app()->call([new SendScheduledAlert(PeriodicReportDueAlert::class), 'handle']);
    }

    private function ofSales(ReportKind $kind, string $start): PeriodicReport
    {
        return PeriodicReport::query()->where('department', Department::Sales)->where('kind', $kind)->where('period_start', $start)->sole();
    }

    private function ofScience(): PeriodicReport
    {
        return PeriodicReport::query()->where('department', Department::ScientificOffice)->sole();
    }
}
