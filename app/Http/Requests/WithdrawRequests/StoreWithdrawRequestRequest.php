<?php

namespace App\Http\Requests\WithdrawRequests;

use App\Enums\ErrorCode;
use App\Enums\LocationType;
use App\Enums\UserType;
use App\Http\Requests\Concerns\ReportsBusinessErrors;
use App\Models\Batch;
use App\Models\Location;
use App\Support\Stock\Balances;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

/**
 * A closed account's stock is collected too, and so is a suspended or expired
 * batch: all of it comes back to the warehouse.
 */
class StoreWithdrawRequestRequest extends FormRequest
{
    use ReportsBusinessErrors;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'rep_id' => ['required', 'integer'],
            'to_location_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:1000'],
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
        $from = null;

        if (! $validator->errors()->has('rep_id')) {
            $from = Location::query()
                ->visibleTo($this->user())
                ->where('type', LocationType::Rep)
                ->where('user_id', (int) $this->input('rep_id'))
                ->whereRelation('user', 'type', UserType::Rep)
                ->first();

            if ($from === null) {
                $this->unknown($validator, 'rep_id', 'rep_id');
            }
        }

        if (! $validator->errors()->has('to_location_id') && ! Location::query()
            ->visibleTo($this->user())
            ->where('type', LocationType::Warehouse)
            ->where('is_active', true)
            ->whereKey((int) $this->input('to_location_id'))
            ->exists()) {
            $this->unknown($validator, 'to_location_id', 'to_location_id');
        }

        $this->checkLines($validator, $from);
    }

    private function checkLines(Validator $validator, ?Location $from): void
    {
        $lines = $this->input('lines');

        if (! is_array($lines) || ! array_is_list($lines)) {
            return;
        }

        $batches = Batch::query()->findMany(array_filter(array_column(array_filter($lines, 'is_array'), 'batch_id'), 'is_numeric'))->keyBy('id');
        $balances = $from === null ? null : DB::query()
            ->fromSub(Balances::query(), 's')
            ->where('location_id', $from->id)
            ->whereIn('batch_id', $batches->keys())
            ->pluck('quantity', 'batch_id');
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

            if (isset($seen[$batch->id])) {
                $validator->errors()->add("lines.{$index}.batch_id", __('validation.duplicate_line'));

                continue;
            }

            $seen[$batch->id] = true;

            if ($balances !== null && $valid('quantity') && (int) $line['quantity'] > max(0, (int) $balances->get($batch->id, 0))) {
                $this->break($validator, "lines.{$index}.quantity", ErrorCode::InsufficientStock);
            }
        }
    }

    private function unknown(Validator $validator, string $field, string $attribute): void
    {
        $validator->errors()->add($field, __('validation.exists', ['attribute' => __("validation.attributes.{$attribute}")]));
    }
}
