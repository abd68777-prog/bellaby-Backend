<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Holiday;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Holidays;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final readonly class SaveHoliday
{
    public function __construct(
        private BusinessCalendar $calendar,
        private Holidays $holidays,
    ) {}

    /**
     * Adds a holiday for each day of the range, all of them or none.
     *
     * @return Holiday The first day.
     *
     * @throws ApiException When the range starts in the past or has a day already added.
     */
    public function create(User $user, string $name, string $from, string $to): Holiday
    {
        if ($from < $this->calendar->today()) {
            throw ApiException::forField(ErrorCode::HolidayInPast, 'date');
        }

        try {
            $first = DB::transaction(function () use ($user, $name, $from, $to): Holiday {
                $days = [];

                for ($day = CarbonImmutable::parse($from); $day->format('Y-m-d') <= $to; $day = $day->addDay()) {
                    $holiday = Holiday::query()->create(['date' => $day->format('Y-m-d'), 'name' => $name, 'created_by' => $user->id]);
                    $holiday->recordAudit(AuditAction::HolidayCreate, after: $holiday->auditSnapshot());
                    $days[] = $holiday;
                }

                return $days[0];
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiException::forField(ErrorCode::HolidayDuplicate, 'date');
        }

        $this->holidays->forget();

        return $first;
    }

    /**
     * @throws ApiException When the day has come.
     */
    public function delete(Holiday $holiday): void
    {
        if ($holiday->date <= $this->calendar->today()) {
            throw new ApiException(ErrorCode::HolidayInPast, status: 409);
        }

        DB::transaction(function () use ($holiday): void {
            $holiday->recordAudit(AuditAction::HolidayDelete, before: $holiday->auditSnapshot());
            $holiday->delete();
        });

        $this->holidays->forget();
    }
}
