<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\BudgetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What a category may cost in a month. It may change until the month is
 * closed.
 *
 * @property int $id
 * @property string $month Y-m.
 * @property int $expense_category_id
 * @property ?numeric-string $amount Null once it is taken back.
 */
#[Fillable(['month', 'expense_category_id', 'amount'])]
class Budget extends Model
{
    use Auditable;

    /** @use HasFactory<BudgetFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return ['month' => $this->month, 'category_id' => $this->expense_category_id, 'budget' => $this->amount];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
