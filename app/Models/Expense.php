<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a category cost in a month, in all. The accountant enters it, and may
 * change it until the month is closed.
 *
 * @property int $id
 * @property string $month Y-m.
 * @property int $expense_category_id
 * @property numeric-string $amount
 * @property ?int $entered_by Null for what the system worked out.
 * @property ?CarbonImmutable $entered_at
 * @property bool $is_final Whether the month was closed with it.
 * @property ?User $enterer
 * @property ExpenseCategory $category
 */
#[Fillable(['month', 'expense_category_id', 'amount', 'entered_by', 'entered_at', 'is_final'])]
class Expense extends Model
{
    use Auditable;

    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    /**
     * The permission that entering one takes.
     */
    public const string ENTER = 'expenses.enter';

    /** @var array<string, mixed> */
    protected $attributes = ['is_final' => false];

    /**
     * @return BelongsTo<User, $this>
     */
    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /**
     * @return BelongsTo<ExpenseCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'month' => $this->month,
            'category_id' => $this->expense_category_id,
            'actual' => $this->amount,
            'entered_at' => $this->entered_at,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'entered_at' => 'immutable_datetime', 'is_final' => 'boolean'];
    }
}
