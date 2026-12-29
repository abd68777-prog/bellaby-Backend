<?php

namespace App\Http\Requests\Flags;

use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Http\Requests\ListRequest;
use Illuminate\Validation\Rule;

/**
 * The whole summary comes at once in one order, so it takes no `sort`.
 */
class ListFlagSubjectsRequest extends ListRequest
{
    /**
     * @return list<FlagStatus>
     */
    public function statuses(): array
    {
        return array_map(FlagStatus::from(...), $this->validated('status') ?? []);
    }

    public function type(): ?FlagType
    {
        return $this->enum('type', FlagType::class);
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
        return ['status'];
    }

    protected function filters(): array
    {
        return [
            'type' => [Rule::enum(FlagType::class)],
            'status' => ['array'],
            'status.*' => [Rule::enum(FlagStatus::class)],
        ];
    }
}
