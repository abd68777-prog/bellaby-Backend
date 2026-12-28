<?php

namespace App\Http\Requests\StockCounts;

use App\Enums\LocationType;
use App\Enums\SystemRole;
use App\Models\Location;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Only warehouses are counted, and only a warehouse worker is given one.
 */
class StoreStockCountRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'location_id' => ['required', 'integer'],
            'assigned_to' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('location_id') && ! Location::query()
                ->visibleTo($this->user())
                ->where('type', LocationType::Warehouse)
                ->where('is_active', true)
                ->whereKey($this->integer('location_id'))
                ->exists()) {
                $this->unknown($validator, 'location_id');
            }

            if ($this->filled('assigned_to') && ! $validator->errors()->has('assigned_to') && ! User::query()
                ->whereNull('deactivated_at')
                ->whereHas('roles', fn (Builder $roles) => $roles->where('name', SystemRole::WarehouseWorker))
                ->whereKey($this->integer('assigned_to'))
                ->exists()) {
                $this->unknown($validator, 'assigned_to');
            }
        }];
    }

    private function unknown(Validator $validator, string $field): void
    {
        $validator->errors()->add($field, __('validation.exists', ['attribute' => __("validation.attributes.{$field}")]));
    }
}
