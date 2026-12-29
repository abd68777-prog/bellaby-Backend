<?php

namespace App\Models;

use App\Enums\CloseSource;
use App\Enums\DayStatus;
use App\Enums\FlagRefType;
use App\Enums\VisitEndSource;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Database\Factories\AttendanceSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One day of a representative's work, from its start to its end.
 *
 * @property int $id
 * @property string $client_uuid
 * @property int $rep_id
 * @property string $work_date Business date, Y-m-d.
 * @property int $planned_visits
 * @property CarbonImmutable $started_at
 * @property float $start_lat
 * @property float $start_lng
 * @property float $start_accuracy_m
 * @property bool $start_is_mock
 * @property ?CarbonImmutable $ended_at
 * @property ?float $end_lat
 * @property ?float $end_lng
 * @property ?float $end_accuracy_m
 * @property ?bool $end_is_mock
 * @property ?CloseSource $close_source
 * @property bool $is_holiday
 * @property User $rep
 * @property ?DailyReport $report
 * @property Collection<int, Flag> $flags
 */
#[Fillable(['client_uuid', 'rep_id', 'work_date', 'planned_visits', 'started_at', 'start_lat', 'start_lng', 'start_accuracy_m', 'start_is_mock', 'ended_at', 'end_lat', 'end_lng', 'end_accuracy_m', 'end_is_mock', 'close_source', 'is_holiday'])]
class AttendanceSession extends Model
{
    /** @use HasFactory<AttendanceSessionFactory> */
    use HasFactory;

    /**
     * What `App\Http\Resources\AttendanceSessionResource` reads.
     */
    public const array RELATIONS = ['rep', 'report', 'flags.subject', 'flags.closer', 'flags.investigation'];

    /** @var array<string, mixed> */
    protected $attributes = ['start_is_mock' => false, 'is_holiday' => false];

    /**
     * Null while the day is open.
     */
    public function durationMinutes(): ?int
    {
        return $this->ended_at === null ? null : (int) $this->started_at->diffInMinutes($this->ended_at);
    }

    public function isFullDay(int $workdayHours): ?bool
    {
        $minutes = $this->durationMinutes();

        return $minutes === null ? null : $minutes >= $workdayHours * 60;
    }

    public function dayStatus(int $workdayHours): DayStatus
    {
        return match (true) {
            $this->ended_at === null => DayStatus::Open,
            $this->is_holiday => DayStatus::Holiday,
            $this->close_source === CloseSource::Auto => DayStatus::AutoClosed,
            $this->isFullDay($workdayHours) === true => DayStatus::FullDay,
            default => DayStatus::ShortDay,
        };
    }

    /**
     * When a visit last shows the representative at work, or when the day began
     * if none does. It stays within the day.
     */
    public function lastActivityAt(BusinessCalendar $calendar): CarbonImmutable
    {
        $latest = $this->visits()->get(['id', 'started_at', 'ended_at', 'end_source'])
            ->map(fn (Visit $visit): CarbonImmutable => CarbonImmutable::instance(match ($visit->end_source) {
                // An end the system made up shows nobody at work.
                VisitEndSource::AutoDevice, VisitEndSource::AutoServer => $visit->started_at,
                default => $visit->ended_at ?? $visit->started_at,
            }))
            ->max() ?? $this->started_at;

        return $latest->min($calendar->endOfDay($this->work_date)->subSecond())->max($this->started_at);
    }

    /**
     * @return HasMany<Visit, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rep_id');
    }

    /**
     * @return HasOne<DailyReport, $this>
     */
    public function report(): HasOne
    {
        return $this->hasOne(DailyReport::class);
    }

    /**
     * @return HasMany<Flag, $this>
     */
    public function flags(): HasMany
    {
        return $this->hasMany(Flag::class, 'ref_id')->where('ref_type', FlagRefType::AttendanceSession)->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'planned_visits' => 'integer',
            'started_at' => 'immutable_datetime',
            'start_lat' => 'float',
            'start_lng' => 'float',
            'start_accuracy_m' => 'float',
            'start_is_mock' => 'boolean',
            'ended_at' => 'immutable_datetime',
            'end_lat' => 'float',
            'end_lng' => 'float',
            'end_accuracy_m' => 'float',
            'end_is_mock' => 'boolean',
            'close_source' => CloseSource::class,
            'is_holiday' => 'boolean',
        ];
    }
}
