<?php

namespace App\Http\Requests\Devices;

use App\Enums\DeviceChangeRequestStatus;
use App\Http\Requests\ListRequest;
use App\Models\DeviceChangeRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListDeviceChangeRequestsRequest extends ListRequest
{
    /**
     * @param  Builder<DeviceChangeRequest>  $query
     * @return Builder<DeviceChangeRequest>
     */
    public function applyFilters(Builder $query): Builder
    {
        return $query->where($this->safe()->only(['status']));
    }

    /**
     * What was requested first is due first, so `created_at` stands for `due_at`.
     */
    protected function sorts(): array
    {
        return [
            'pending_first' => fn (Builder $query) => $query
                ->orderByRaw('CASE WHEN status = ? THEN created_at END IS NULL', [DeviceChangeRequestStatus::Pending->value])
                ->orderByRaw('CASE WHEN status = ? THEN created_at END', [DeviceChangeRequestStatus::Pending->value])
                ->orderByDesc('created_at'),
        ];
    }

    protected function defaultSort(): string
    {
        return 'pending_first';
    }

    protected function filters(): array
    {
        return ['status' => [Rule::enum(DeviceChangeRequestStatus::class)]];
    }
}
