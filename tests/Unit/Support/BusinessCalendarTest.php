<?php

namespace Tests\Unit\Support;

use App\Support\BusinessCalendar;
use App\Support\Holidays;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class BusinessCalendarTest extends TestCase
{
    private BusinessCalendar $calendar;

    protected function setUp(): void
    {
        parent::setUp();

        $holidays = $this->createStub(Holidays::class);
        $holidays->method('has')->willReturnCallback(fn (string $date): bool => $date === '2027-01-03');
        $this->calendar = new BusinessCalendar('Asia/Damascus', $holidays);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_today_and_the_month_change_at_midnight_in_damascus(): void
    {
        CarbonImmutable::setTestNow('2026-11-30T20:59:59Z');
        $this->assertSame('2026-11-30', $this->calendar->today());
        $this->assertSame('2026-11', $this->calendar->currentMonth());

        CarbonImmutable::setTestNow('2026-11-30T21:00:00Z');
        $this->assertSame('2026-12-01', $this->calendar->today());
        $this->assertSame('2026-12', $this->calendar->currentMonth());
    }

    public function test_a_day_spans_midnight_to_midnight_in_damascus(): void
    {
        $this->assertSame('2026-11-24T21:00:00Z', $this->calendar->startOfDay('2026-11-25')->toIso8601ZuluString());
        $this->assertSame('2026-11-25T21:00:00Z', $this->calendar->endOfDay('2026-11-25')->toIso8601ZuluString());
    }

    public function test_work_hours_do_not_pass_on_an_official_holiday(): void
    {
        // 2027-01-03 is a Sunday.
        $this->assertSame(
            '2027-01-04T07:00:00Z',
            $this->calendar->addWorkHours(CarbonImmutable::parse('2027-01-02T07:00:00Z'), 24)->toIso8601ZuluString(),
        );
    }

    public function test_work_hours_pass_on_every_day_but_friday(): void
    {
        $after = fn (string $instant, int $hours): string => $this->calendar->addWorkHours(CarbonImmutable::parse($instant), $hours)->toIso8601ZuluString();

        // 2026-11-27 is a Friday.
        $this->assertSame('2026-11-25T07:00:00Z', $after('2026-11-24T07:00:00Z', 24));
        $this->assertSame('2026-11-28T07:00:00Z', $after('2026-11-26T07:00:00Z', 24));
        $this->assertSame('2026-11-28T21:00:00Z', $after('2026-11-27T07:00:00Z', 24));
        $this->assertSame('2026-12-05T07:00:00Z', $after('2026-11-26T07:00:00Z', 24 * 7));
        $this->assertSame('2026-11-26T21:00:00Z', $after('2026-11-25T21:00:00Z', 24));
    }

    public function test_the_work_hours_between_two_instants_leave_out_the_days_off(): void
    {
        $between = fn (string $from, string $to): float => $this->calendar->workHoursBetween(CarbonImmutable::parse($from), CarbonImmutable::parse($to));

        $this->assertSame(1.5, $between('2026-11-24T07:00:00Z', '2026-11-24T08:30:00Z'));
        // 2026-11-27 is a Friday, and 2027-01-03 a holiday after a Saturday.
        $this->assertSame(24.0, $between('2026-11-26T07:00:00Z', '2026-11-28T07:00:00Z'));
        $this->assertSame(24.0, $between('2027-01-02T07:00:00Z', '2027-01-04T07:00:00Z'));
        $this->assertSame(0.0, $between('2026-11-27T07:00:00Z', '2026-11-27T19:00:00Z'));
        $this->assertSame(0.0, $between('2026-11-24T08:00:00Z', '2026-11-24T07:00:00Z'));
    }

    public function test_a_month_spans_its_first_midnight_to_the_next_months(): void
    {
        $this->assertSame('2026-01-31T21:00:00Z', $this->calendar->startOfMonth('2026-02')->toIso8601ZuluString());
        $this->assertSame('2026-02-28T21:00:00Z', $this->calendar->endOfMonth('2026-02')->toIso8601ZuluString());
    }
}
