<?php

namespace App\Http\Requests\Devices;

use App\Enums\DeviceStatus;
use App\Http\Requests\ListRequest;
use App\Models\Device;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListDevicesRequest extends ListRequest
{
    /**
     * @param  Builder<Device>  $query
     * @return Builder<Device>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $query
            ->when($this->filled('q'), fn (Builder $query) => $query->where(fn (Builder $query) => $this
                ->applySearch($query, ['identifier', 'name'])
                ->orWhereHas('user', fn (Builder $users) => $this->applySearch($users, ['name', 'phone']))))
            ->when($filters->has('status'), fn (Builder $query) => $query->whereNull('revoked_at', not: $filters['status'] === DeviceStatus::Revoked->value))
            // A phone that never synced counts from the day it was bound.
            ->when($filters->has('stale_hours'), fn (Builder $query) => $query->whereRaw(
                'COALESCE(last_sync_at, bound_at) <= ?',
                [now()->subHours((int) $filters['stale_hours'])],
            ))
            ->where($filters->only(['user_id']));
    }

    protected function sorts(): array
    {
        return ['bound_at' => 'bound_at'];
    }

    protected function defaultSort(): string
    {
        return '-bound_at';
    }

    protected function filters(): array
    {
        return [
            'user_id' => ['integer'],
            'status' => [Rule::enum(DeviceStatus::class)],
            'stale_hours' => ['integer', 'min:0', 'max:100000'],
        ];
    }
}
