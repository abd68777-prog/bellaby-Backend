<?php

namespace App\Http\Requests\AgentReturns;

use App\Enums\BatchStatus;
use App\Enums\ErrorCode;
use App\Enums\ListKey;
use App\Http\Requests\Concerns\ReportsBusinessErrors;
use App\Models\Agent;
use App\Models\Batch;
use App\Models\ListEntry;
use App\Models\User;
use App\Support\Stock\Balances;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * An agency's account asks for itself; a sales manager for an agent that can no
 * longer ask.
 */
class StoreAgentReturnRequest extends FormRequest
{
    use ReportsBusinessErrors;

    public function authorize(): bool
    {
        return $this->actor()->checkPermissionTo($this->actor()->agent_id === null ? 'agent_returns.create_on_behalf' : 'agent_returns.create');
    }

    public function actor(): User
    {
        /** @var User */
        return $this->user();
    }

    public function agentId(): int
    {
        return $this->actor()->agent_id ?? $this->integer('agent_id');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $own = $this->actor()->agent_id;

        return [
            'agent_id' => $own === null ? ['required', 'integer'] : ['nullable', 'integer', Rule::in([$own])],
            'reason_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'list', 'min:1'],
            'lines.*' => ['array'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.batch_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [$this->check(...)];
    }

    protected function businessCodes(): array
    {
        return [ErrorCode::InsufficientStock];
    }

    private function check(Validator $validator): void
    {
        if ($validator->errors()->has('agent_id')) {
            return;
        }

        if ($this->actor()->agent_id === null) {
            $agent = Agent::query()->visibleTo($this->actor())->find($this->agentId());

            if ($agent === null) {
                $this->unknown($validator, 'agent_id', 'agent_id');

                return;
            }

            if ($agent->canActForItself()) {
                $validator->errors()->add('agent_id', __('validation.agent_active'));
            }
        }

        $this->checkReason($validator, $this->checkLines($validator));
    }

    /**
     * A suspended batch gives the reason itself; otherwise one is chosen.
     *
     * @param  Collection<int, Batch>  $batches
     */
    private function checkReason(Validator $validator, Collection $batches): void
    {
        if ($validator->errors()->has('reason_id') || $batches->contains(fn (Batch $batch): bool => $batch->status === BatchStatus::Suspended)) {
            return;
        }

        if (! $this->filled('reason_id')) {
            $validator->errors()->add('reason_id', __('validation.required', ['attribute' => __('validation.attributes.reason_id')]));

            return;
        }

        $isUsable = ListEntry::query()
            ->whereKey($this->integer('reason_id'))
            ->where(['list_key' => ListKey::AgentReturnReasons, 'is_active' => true])
            ->whereNull('system_key')
            ->exists();

        if (! $isUsable) {
            $this->unknown($validator, 'reason_id', 'reason_id');
        }
    }

    /**
     * @return Collection<int, Batch> The batches of the lines that name one.
     */
    private function checkLines(Validator $validator): Collection
    {
        $lines = $this->input('lines');

        if (! is_array($lines) || ! array_is_list($lines)) {
            return new Collection;
        }

        $batches = Batch::query()->findMany(array_filter(array_column(array_filter($lines, 'is_array'), 'batch_id'), 'is_numeric'))->keyBy('id');
        $available = DB::query()
            ->fromSub(Balances::query(), 's')
            ->join('locations', 'locations.id', 's.location_id')
            ->where('locations.agent_id', $this->agentId())
            ->whereIn('s.batch_id', $batches->keys())
            ->pluck('s.quantity', 's.batch_id');
        $seen = [];

        foreach ($lines as $index => $line) {
            $valid = fn (string $field): bool => is_array($line) && ! $validator->errors()->has("lines.{$index}.{$field}");

            if (! $valid('item_id') || ! $valid('batch_id')) {
                continue;
            }

            $batch = $batches->get((int) $line['batch_id']);

            if ($batch === null || $batch->item_id !== (int) $line['item_id']) {
                $this->unknown($validator, "lines.{$index}.batch_id", 'batch_id');

                continue;
            }

            // Two lines could each fit the stock and not together.
            if (isset($seen[$batch->id])) {
                $validator->errors()->add("lines.{$index}.batch_id", __('validation.duplicate_line'));

                continue;
            }

            $seen[$batch->id] = true;

            if ($valid('quantity') && (int) $line['quantity'] > (int) $available->get($batch->id, 0)) {
                $this->break($validator, "lines.{$index}.quantity", ErrorCode::InsufficientStock);
            }
        }

        return $batches->toBase();
    }

    private function unknown(Validator $validator, string $field, string $attribute): void
    {
        $validator->errors()->add($field, __('validation.exists', ['attribute' => __("validation.attributes.{$attribute}")]));
    }
}
