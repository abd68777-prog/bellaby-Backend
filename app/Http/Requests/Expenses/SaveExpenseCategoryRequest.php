<?php

namespace App\Http\Requests\Expenses;

use App\Models\ExpenseCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new category, or what changes in one.
 */
class SaveExpenseCategoryRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $id = $this->route('id');
        $name = ['required', 'string', 'max:150', Rule::unique(ExpenseCategory::class, 'name')->ignore($id)];

        return $id === null ? ['name' => $name] : [
            'name' => ['sometimes', ...$name],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * @return array{name?: string, is_active?: bool}
     */
    public function changes(): array
    {
        $changes = $this->validated();

        if (isset($changes['is_active'])) {
            $changes['is_active'] = (bool) $changes['is_active'];
        }

        return $changes;
    }
}
