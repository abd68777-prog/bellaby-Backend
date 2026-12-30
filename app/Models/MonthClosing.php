<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\MonthClosingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A business month. Once it is closed its figures are final.
 *
 * @property int $id
 * @property string $month Y-m.
 * @property ?CarbonImmutable $closed_at
 */
#[Fillable(['month', 'closed_at'])]
class MonthClosing extends Model
{
    use Auditable;

    /** @use HasFactory<MonthClosingFactory> */
    use HasFactory;

    public static function isClosed(string $month): bool
    {
        return self::query()->where('month', $month)->whereNotNull('closed_at')->exists();
    }

    /**
     * The latest closed month (Y-m), or null before the first closing.
     */
    public static function lastClosed(): ?string
    {
        return self::query()->whereNotNull('closed_at')->max('month');
    }

    /**
     * Holds the month until the transaction ends, so that nothing is written to
     * it while it is being closed. Call it first: a plain read before it would
     * fix what the transaction sees.
     */
    public static function lock(string $month): self
    {
        // Locks the row whether or not it was there.
        self::query()->upsert([['month' => $month]], ['month'], ['month']);

        return self::query()->where('month', $month)->lockForUpdate()->sole();
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['month', 'closed_at']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['closed_at' => 'immutable_datetime'];
    }
}
