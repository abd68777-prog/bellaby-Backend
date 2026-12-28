<?php

namespace App\Http\Requests\Stock;

use App\Enums\ItemType;
use App\Enums\LocationType;
use App\Http\Requests\ListRequest;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

class ListBalancesRequest extends ListRequest
{
    /**
     * The past moment asked about, if any.
     */
    public function at(): ?CarbonImmutable
    {
        $at = $this->validated('at');

        return $at === null ? null : CarbonImmutable::parse($at)->utc();
    }

    protected function sorts(): array
    {
        return [];
    }

    protected function defaultSort(): string
    {
        return '';
    }

    protected function listFilters(): array
    {
        return ['include'];
    }

    protected function booleanFilters(): array
    {
        return ['include_zero'];
    }

    protected function filters(): array
    {
        return [
            'location_id' => ['integer'],
            'location_type' => [Rule::enum(LocationType::class)],
            'item_id' => ['integer'],
            'item_type' => [Rule::enum(ItemType::class)],
            'batch_id' => ['integer'],
            'at' => ['date'],
            'group_by' => [Rule::in(['batch', 'item'])],
            'user_id' => ['integer'],
            'include_zero' => ['boolean'],
            'include' => ['array'],
            'include.*' => [Rule::in(['distributed_month'])],
        ];
    }
}
