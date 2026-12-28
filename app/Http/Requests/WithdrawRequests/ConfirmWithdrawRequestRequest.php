<?php

namespace App\Http\Requests\WithdrawRequests;

use App\Enums\ErrorCode;
use App\Http\Requests\Concerns\ReportsBusinessErrors;
use App\Models\WithdrawRequest;
use App\Models\WithdrawRequestLine;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * What came back of each line. Every line of the request is named: one left
 * out would blame the representative for all of it.
 */
class ConfirmWithdrawRequestRequest extends FormRequest
{
    use ReportsBusinessErrors;

    private ?WithdrawRequest $withdrawRequest = null;

    /**
     * The one in the address; a 404 when the user does not see it.
     */
    public function withdrawRequest(): WithdrawRequest
    {
        return $this->withdrawRequest ??= WithdrawRequest::query()->visibleTo($this->user())->with('lines.batch')->findOrFail((int) $this->route('id'));
    }

    /**
     * @return array<int, int> The quantity of each batch, by batch.
     */
    public function actualQuantities(): array
    {
        /** @var list<array{batch_id: int|string, actual_quantity: int|string}> $lines */
        $lines = $this->validated('lines');
        $quantities = [];

        foreach ($lines as $line) {
            $quantities[(int) $line['batch_id']] = (int) $line['actual_quantity'];
        }

        return $quantities;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'list', 'min:1'],
            'lines.*' => ['array'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.batch_id' => ['required', 'integer'],
            'lines.*.actual_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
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
        return [ErrorCode::ExceedsRequested];
    }

    private function check(Validator $validator): void
    {
        $asked = $this->withdrawRequest()->lines->keyBy('batch_id');
        $lines = $this->input('lines');

        if (! is_array($lines) || ! array_is_list($lines)) {
            return;
        }

        $seen = [];

        foreach ($lines as $index => $line) {
            $valid = fn (string $field): bool => is_array($line) && ! $validator->errors()->has("lines.{$index}.{$field}");

            if (! $valid('item_id') || ! $valid('batch_id')) {
                continue;
            }

            /** @var ?WithdrawRequestLine $requested */
            $requested = $asked->get((int) $line['batch_id']);

            if ($requested === null || $requested->batch->item_id !== (int) $line['item_id']) {
                $validator->errors()->add("lines.{$index}.batch_id", __('validation.line_not_requested'));
            } elseif (isset($seen[$requested->batch_id])) {
                $validator->errors()->add("lines.{$index}.batch_id", __('validation.duplicate_line'));
            } else {
                $seen[$requested->batch_id] = true;

                if ($valid('actual_quantity') && (int) $line['actual_quantity'] > $requested->requested_quantity) {
                    $this->break($validator, "lines.{$index}.actual_quantity", ErrorCode::ExceedsRequested);
                }
            }
        }

        if (count($seen) < $asked->count() && $validator->errors()->isEmpty()) {
            $validator->errors()->add('lines', __('validation.missing_requested_lines'));
        }
    }
}
