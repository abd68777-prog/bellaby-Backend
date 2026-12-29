<?php

namespace App\Models;

use App\Auth\DataScope;
use App\Enums\RatingScale;
use App\Models\Concerns\Auditable;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Database\Factories\DailyReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a representative writes when ending a day.
 *
 * @property int $id
 * @property string $client_uuid
 * @property int $attendance_session_id
 * @property string $top_result
 * @property string $top_problem
 * @property string $next_day_plan
 * @property CarbonImmutable $submitted_at_device
 * @property CarbonImmutable $received_at
 * @property ?int $sync_batch_id
 * @property ?RatingScale $rating_score
 * @property ?string $rating_comment
 * @property ?int $rated_by
 * @property ?CarbonImmutable $rated_at
 * @property ?bool $rated_within_work_hours
 * @property AttendanceSession $session
 * @property Collection<int, DailyReportNote> $notes
 * @property ?User $rater
 * @property ?SyncBatch $syncBatch
 */
#[Fillable(['client_uuid', 'attendance_session_id', 'top_result', 'top_problem', 'next_day_plan', 'submitted_at_device', 'received_at', 'sync_batch_id', 'rating_score', 'rating_comment', 'rated_by', 'rated_at', 'rated_within_work_hours'])]
class DailyReport extends Model
{
    use Auditable;

    /** @use HasFactory<DailyReportFactory> */
    use HasFactory;

    /**
     * The permission that rating one and adding to it take.
     */
    public const string RATE = 'daily_reports.rate';

    /**
     * How long a supervisor has to rate one, from when it arrived.
     */
    public const int RATING_WORK_HOURS = 24;

    /**
     * What `App\Http\Resources\DailyReportResource` reads.
     */
    public const array RELATIONS = [
        'session.rep.governorates.region', 'session.visits.visitPoint.governorate.region', 'session.visits.items.item',
        'session.visits.notMetReason', 'notes.author', 'rater', 'syncBatch',
    ];

    /**
     * A representative sees their own, a supervisor those of their
     * governorates' representatives.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('session', fn (Builder $session) => DataScope::of($user)->limitByRep($session, 'rep_id'));
    }

    /**
     * The end of the time to rate it, whether or not it was rated.
     */
    public function ratingDeadline(): CarbonImmutable
    {
        return app(BusinessCalendar::class)->addWorkHours($this->received_at, self::RATING_WORK_HOURS);
    }

    /**
     * Sent before the midnight that ended its day. A phone whose clock was off
     * when it sent it has its time set right first.
     */
    public function isOnTime(): bool
    {
        $sentAt = $this->submitted_at_device->subMinutes($this->syncBatch->skew_minutes ?? 0);

        return $sentAt->lessThan(app(BusinessCalendar::class)->endOfDay($this->session->work_date));
    }

    /**
     * @return BelongsTo<AttendanceSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }

    /**
     * @return HasMany<DailyReportNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(DailyReportNote::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rated_by');
    }

    /**
     * @return BelongsTo<SyncBatch, $this>
     */
    public function syncBatch(): BelongsTo
    {
        return $this->belongsTo(SyncBatch::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'session_id' => $this->attendance_session_id,
            'score' => $this->rating_score,
            'comment' => $this->rating_comment,
            ...$this->only(['rated_by', 'rated_at']),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submitted_at_device' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'rating_score' => RatingScale::class,
            'rated_at' => 'immutable_datetime',
            'rated_within_work_hours' => 'boolean',
        ];
    }
}
