<?php

namespace App\Models;

use App\Enums\ExpenseKind;
use App\Models\Concerns\Auditable;
use Database\Factories\ExpenseCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What the company spends on. Never deleted: deactivated.
 *
 * @property int $id
 * @property string $name
 * @property ExpenseKind $kind
 * @property bool $is_active
 * @property ?string $system_key
 * @property ?string $first_month Y-m, the month it was added in. Null for one that every month has.
 */
#[Fillable(['name', 'kind', 'is_active', 'first_month'])]
class ExpenseCategory extends Model
{
    use Auditable;

    /** @use HasFactory<ExpenseCategoryFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'kind' => 'ENTERED'];

    /**
     * Those that a month which is not closed has.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInMonth(Builder $query, string $month): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $started) => $started->whereNull('first_month')->orWhere('first_month', '<=', $month));
    }

    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['name', 'kind', 'is_active']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => ExpenseKind::class, 'is_active' => 'boolean'];
    }
}
