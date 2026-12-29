<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\MonthClosingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A business month whose figures are final.
 *
 * @property int $id
 * @property string $month Y-m.
 * @property CarbonImmutable $closed_at
 */
#[Fillable(['month', 'closed_at'])]
class MonthClosing extends Model
{
    /** @use HasFactory<MonthClosingFactory> */
    use HasFactory;

    public static function isClosed(string $month): bool
    {
        return self::query()->where('month', $month)->exists();
    }

    /**
     * The latest closed month (Y-m), or null before the first closing.
     */
    public static function lastClosed(): ?string
    {
        return self::query()->max('month');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['closed_at' => 'immutable_datetime'];
    }
}
