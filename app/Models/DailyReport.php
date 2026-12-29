<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\DailyReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
 */
#[Fillable(['client_uuid', 'attendance_session_id', 'top_result', 'top_problem', 'next_day_plan', 'submitted_at_device', 'received_at', 'sync_batch_id'])]
class DailyReport extends Model
{
    /** @use HasFactory<DailyReportFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<AttendanceSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submitted_at_device' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
        ];
    }
}
