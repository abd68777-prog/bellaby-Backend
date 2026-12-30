<?php

namespace App\Http\Requests\Scoring;

use App\Enums\SystemRole;
use App\Http\Requests\Concerns\ReadsMonth;
use App\Models\MonthlyScore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListScoresRequest extends FormRequest
{
    use ReadsMonth;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m'],
            'user_id' => ['integer'],
            'role_key' => ['string', Rule::in(array_column(SystemRole::rated(), 'value'))],
            'group_id' => ['integer'],
            'has_manual_item' => ['boolean'],
        ];
    }

    /**
     * @param  Collection<int, MonthlyScore>  $scores
     * @return Collection<int, MonthlyScore>
     */
    public function applyFilters(Collection $scores): Collection
    {
        return $scores
            ->when($this->filled('user_id'), fn (Collection $scores) => $scores->where('user_id', $this->integer('user_id')))
            ->when($this->filled('role_key'), fn (Collection $scores) => $scores->where('role_key', SystemRole::from($this->validated('role_key'))))
            ->when($this->filled('group_id'), fn (Collection $scores) => $scores->where('comparison_group_id', $this->integer('group_id')))
            ->when($this->filled('has_manual_item'), fn (Collection $scores) => $scores->where('has_manual_item', $this->boolean('has_manual_item')))
            ->values();
    }

    /**
     * Clients write a yes or no as `true` and `false`.
     */
    protected function prepareForValidation(): void
    {
        if (in_array($this->query('has_manual_item'), ['true', 'false'], true)) {
            // Not merge(): that fills the body when the client sends a JSON header.
            $this->query->set('has_manual_item', $this->query('has_manual_item') === 'true' ? '1' : '0');
        }
    }
}
