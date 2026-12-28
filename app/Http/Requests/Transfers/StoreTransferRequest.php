<?php

namespace App\Http\Requests\Transfers;

use App\Enums\BatchStatus;
use App\Enums\ErrorCode;
use App\Enums\LocationType;
use App\Enums\SampleRequestStatus;
use App\Http\Requests\Concerns\ReportsBusinessErrors;
use App\Models\Batch;
use App\Models\Item;
use App\Models\Location;
use App\Models\SampleRequest;
use App\Support\BusinessCalendar;
use App\Support\Stock\Balances;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

class StoreTransferRequest extends FormRequest
{
    use ReportsBusinessErrors;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from_location_id' => ['required', 'integer'],
            'to_location_id' => ['required', 'integer'],
            'sample_request_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'list', 'min:1'],
            'lines.*' => ['array'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.batch_id' => ['required', 'integer'],
            // Keeps sums of quantities inside the columns.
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
        return [ErrorCode::ItemTypeNotAllowedHere, ErrorCode::BatchExpired, ErrorCode::BatchSuspended, ErrorCode::ItemNotRequested, ErrorCode::ExceedsRequested, ErrorCode::InsufficientStock];
    }

    private function check(Validator $validator): void
    {
        $from = $this->place($validator, 'from_location_id', [LocationType::Warehouse]);
        $to = $this->place($validator, 'to_location_id', [LocationType::Agent, LocationType::Rep]);

        $this->checkLines($validator, $from, $to);
        $this->checkSampleRequest($validator, $to);
    }

    /**
     * A transfer that answers a request goes to its representative, and holds
     * no more of an item than was asked, over all of its batches.
     */
    private function checkSampleRequest(Validator $validator, ?Location $to): void
    {
        if (! $this->filled('sample_request_id') || $validator->errors()->has('sample_request_id')) {
            return;
        }

        $request = SampleRequest::query()->visibleTo($this->user())->with('lines')->find((int) $this->input('sample_request_id'));

        if ($request === null) {
            $this->unknown($validator, 'sample_request_id', 'sample_request_id');

            return;
        }

        if ($request->status !== SampleRequestStatus::New) {
            $validator->errors()->add('sample_request_id', __('validation.sample_request_closed'));

            return;
        }

        if ($to !== null && $to->user_id !== $request->rep_id) {
            $validator->errors()->add('to_location_id', __('validation.sample_request_rep'));
        }

        $requested = $request->lines->pluck('requested_quantity', 'item_id');
        $lines = $this->input('lines');
        $sums = [];

        foreach (is_array($lines) ? $lines : [] as $index => $line) {
            if (! is_array($line) || $validator->errors()->has("lines.{$index}.item_id")) {
                continue;
            }

            $itemId = (int) $line['item_id'];

            if (! $requested->has($itemId)) {
                $this->break($validator, "lines.{$index}.item_id", ErrorCode::ItemNotRequested);
            } elseif (! $validator->errors()->has("lines.{$index}.quantity")) {
                $sums[$itemId] = ($sums[$itemId] ?? 0) + (int) $line['quantity'];

                if ($sums[$itemId] > $requested[$itemId]) {
                    $this->break($validator, "lines.{$index}.quantity", ErrorCode::ExceedsRequested);
                }
            }
        }
    }

    /**
     * @param  list<LocationType>  $types
     */
    private function place(Validator $validator, string $field, array $types): ?Location
    {
        if ($validator->errors()->has($field)) {
            return null;
        }

        $place = Location::query()
            ->visibleTo($this->user())
            ->whereIn('type', $types)
            ->where('is_active', true)
            ->find((int) $this->input($field));

        if ($place === null) {
            $this->unknown($validator, $field, $field);
        }

        return $place;
    }

    private function checkLines(Validator $validator, ?Location $from, ?Location $to): void
    {
        $lines = $this->input('lines');

        if (! is_array($lines) || ! array_is_list($lines)) {
            return;
        }

        $rows = array_filter($lines, 'is_array');
        $ids = fn (string $field): array => array_filter(array_column($rows, $field), 'is_numeric');
        $items = Item::query()->findMany($ids('item_id'))->keyBy('id');
        $batches = Batch::query()->findMany($ids('batch_id'))->keyBy('id');
        $available = $from === null ? null : DB::query()
            ->fromSub(Balances::query(), 's')
            ->where('location_id', $from->id)
            ->whereIn('batch_id', $batches->keys())
            ->pluck('quantity', 'batch_id');
        $today = app(BusinessCalendar::class)->today();
        $seen = [];

        foreach ($lines as $index => $line) {
            $valid = fn (string $field): bool => is_array($line) && ! $validator->errors()->has("lines.{$index}.{$field}");

            if (! $valid('item_id')) {
                continue;
            }

            $item = $items->get((int) $line['item_id']);

            if ($item === null) {
                $this->unknown($validator, "lines.{$index}.item_id", 'item_id');

                continue;
            }

            if (! $item->is_active) {
                $validator->errors()->add("lines.{$index}.item_id", ErrorCode::ItemInactive->message());
            } elseif ($to !== null && ! $to->type->holds($item->type)) {
                $this->break($validator, "lines.{$index}.item_id", ErrorCode::ItemTypeNotAllowedHere);
            }

            if (! $valid('batch_id')) {
                continue;
            }

            $batch = $batches->get((int) $line['batch_id']);

            if ($batch === null || $batch->item_id !== $item->id) {
                $this->unknown($validator, "lines.{$index}.batch_id", 'batch_id');

                continue;
            }

            // Two lines could each fit the stock and not together.
            if (isset($seen[$batch->id])) {
                $validator->errors()->add("lines.{$index}.batch_id", __('validation.duplicate_line'));

                continue;
            }

            $seen[$batch->id] = true;

            if ($batch->expiry_date < $today) {
                $this->break($validator, "lines.{$index}.batch_id", ErrorCode::BatchExpired, __('validation.expired_batch', ['batch' => $batch->batch_no, 'date' => $batch->expiry_date]));
            }

            if ($batch->status === BatchStatus::Suspended) {
                $this->break($validator, "lines.{$index}.batch_id", ErrorCode::BatchSuspended);
            }

            if ($available !== null && $valid('quantity') && (int) $line['quantity'] > (int) $available->get($batch->id, 0)) {
                $this->break($validator, "lines.{$index}.quantity", ErrorCode::InsufficientStock);
            }
        }
    }

    private function unknown(Validator $validator, string $field, string $attribute): void
    {
        $validator->errors()->add($field, __('validation.exists', ['attribute' => __("validation.attributes.{$attribute}")]));
    }
}
