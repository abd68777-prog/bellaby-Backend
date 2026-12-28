<?php

namespace App\Http\Requests\Auth;

use App\Enums\PendingDecisionKind;
use App\Http\Requests\ListRequest;
use Illuminate\Validation\Rule;

/**
 * The list has one order, the oldest first, so it takes no `sort`.
 */
class ListPendingDecisionsRequest extends ListRequest
{
    /**
     * @return list<PendingDecisionKind>
     */
    public function kinds(): array
    {
        return array_map(PendingDecisionKind::from(...), $this->validated('kind') ?? []);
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
        return ['kind'];
    }

    protected function filters(): array
    {
        return [
            'kind' => ['array'],
            'kind.*' => [Rule::enum(PendingDecisionKind::class)],
        ];
    }
}
