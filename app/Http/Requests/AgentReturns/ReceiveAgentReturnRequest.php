<?php

namespace App\Http\Requests\AgentReturns;

use App\Models\AgentReturn;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Everything arrived, unless lines say that less did.
 */
class ReceiveAgentReturnRequest extends FormRequest
{
    private ?AgentReturn $return = null;

    public function agentReturn(): AgentReturn
    {
        /** @var User $user */
        $user = $this->user();

        return $this->return ??= AgentReturn::query()->visibleTo($user)->with('lines')->findOrFail((int) $this->route('id'));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        // A return out of reach is a 404 before anything is said about it.
        $this->agentReturn();

        return [
            'lines' => ['nullable', 'array', 'list'],
            'lines.*' => ['array'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.actual_quantity' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [$this->check(...)];
    }

    /**
     * @return array<int, int> What arrived of each line named, by line.
     */
    public function arrived(): array
    {
        /** @var list<array{line_id: int|string, actual_quantity: int|string}> $lines */
        $lines = $this->validated('lines') ?? [];
        $arrived = [];

        foreach ($lines as $line) {
            $arrived[(int) $line['line_id']] = (int) $line['actual_quantity'];
        }

        return $arrived;
    }

    private function check(Validator $validator): void
    {
        $lines = $this->input('lines');

        if (! is_array($lines) || $validator->errors()->isNotEmpty()) {
            return;
        }

        $sent = $this->agentReturn()->lines->pluck('quantity', 'id');

        foreach ($lines as $index => $line) {
            if (! $sent->has((int) $line['line_id'])) {
                $validator->errors()->add("lines.{$index}.line_id", __('validation.exists', ['attribute' => __('validation.attributes.line_id')]));
            } elseif ((int) $line['actual_quantity'] > $sent[(int) $line['line_id']]) {
                $validator->errors()->add("lines.{$index}.actual_quantity", __('validation.more_than_sent'));
            }
        }
    }
}
