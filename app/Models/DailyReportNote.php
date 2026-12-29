<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\DailyReportNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Added to a daily report after it was sent. Never changed.
 *
 * @property int $id
 * @property ?string $client_uuid
 * @property int $daily_report_id
 * @property int $user_id
 * @property string $text
 * @property CarbonImmutable $created_at
 * @property User $author
 */
#[Fillable(['client_uuid', 'daily_report_id', 'user_id', 'text'])]
class DailyReportNote extends Model
{
    /** @use HasFactory<DailyReportNoteFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<DailyReport, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(DailyReport::class, 'daily_report_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
