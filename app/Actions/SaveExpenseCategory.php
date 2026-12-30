<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\ExpenseCategory;
use App\Support\BusinessCalendar;
use Illuminate\Support\Facades\DB;

/**
 * Adds and changes what the company spends on.
 */
final readonly class SaveExpenseCategory
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * It begins with the current month: one that is over does not wait for it.
     */
    public function create(string $name): ExpenseCategory
    {
        return DB::transaction(function () use ($name): ExpenseCategory {
            $category = ExpenseCategory::query()->create(['name' => $name, 'first_month' => $this->calendar->currentMonth()]);
            $category->recordAudit(AuditAction::ExpenseCategoryCreate, after: $category->auditSnapshot());

            return $category;
        });
    }

    /**
     * @param  array{name?: string, is_active?: bool}  $changes
     *
     * @throws ApiException When one that the system relies on would change.
     */
    public function update(int $id, array $changes): ExpenseCategory
    {
        return DB::transaction(function () use ($id, $changes): ExpenseCategory {
            $category = ExpenseCategory::query()->lockForUpdate()->findOrFail($id);
            $before = $category->auditSnapshot();
            $category->fill($changes);

            if ($category->isSystem() && $category->isDirty()) {
                throw new ApiException(ErrorCode::SystemEntryLocked);
            }

            if ($category->isDirty()) {
                $changed = array_flip(array_keys($category->getDirty()));
                $category->save();
                $category->recordAudit(AuditAction::ExpenseCategoryUpdate, array_intersect_key($before, $changed), array_intersect_key($category->auditSnapshot(), $changed));
            }

            return $category;
        });
    }
}
