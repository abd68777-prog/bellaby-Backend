<?php

namespace App\Http\Requests\Deliveries;

use App\Enums\BatchStatus;
use App\Enums\ErrorCode;
use App\Enums\ItemType;
use App\Enums\SettingGroup;
use App\Http\Requests\Concerns\ReportsBusinessErrors;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Stock\Balances;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

/**
 * The contract's `DeliveryInput`, to save a delivery or to preview it. Only an
 * agency's account delivers, and from its own stock.
 */
class StoreDeliveryRequest extends FormRequest
{
    use ReportsBusinessErrors;

    public function authorize(): bool
    {
        return $this->actor()->agent_id !== null;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer'],
            'expected_payment_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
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

    public function actor(): User
    {
        /** @var User */
        return $this->user();
    }

    protected function businessCodes(): array
    {
        return [ErrorCode::ItemTypeNotAllowedHere, ErrorCode::BatchExpired, ErrorCode::BatchSuspended, ErrorCode::PaymentTermExceeded, ErrorCode::InsufficientStock];
    }

    private function check(Validator $validator): void
    {
        if (! $validator->errors()->has('customer_id') && Customer::query()->where('agent_id', $this->actor()->agent_id)->whereKey((int) $this->input('customer_id'))->doesntExist()) {
            $this->unknown($validator, 'customer_id', 'customer_id');
        }

        $this->checkPaymentDate($validator);
        $this->checkLines($validator);
    }

    private function checkPaymentDate(Validator $validator): void
    {
        if ($validator->errors()->has('expected_payment_date')) {
            return;
        }

        $date = $this->string('expected_payment_date')->toString();
        $today = app(BusinessCalendar::class)->today();
        $term = (int) Setting::valuesOf(SettingGroup::General)['max_payment_term_days'];

        if ($date < $today) {
            $validator->errors()->add('expected_payment_date', __('validation.after_or_equal', ['attribute' => __('validation.attributes.expected_payment_date'), 'date' => $today]));
        } elseif ($date > CarbonImmutable::parse($today)->addDays($term)->toDateString()) {
            $this->break($validator, 'expected_payment_date', ErrorCode::PaymentTermExceeded);
        }
    }

    private function checkLines(Validator $validator): void
    {
        $lines = $this->input('lines');

        if (! is_array($lines) || ! array_is_list($lines)) {
            return;
        }

        $rows = array_filter($lines, 'is_array');
        $ids = fn (string $field): array => array_filter(array_column($rows, $field), 'is_numeric');
        $items = Item::query()->with('currentPrice')->findMany($ids('item_id'))->keyBy('id');
        $batches = Batch::query()->findMany($ids('batch_id'))->keyBy('id');
        $available = DB::query()
            ->fromSub(Balances::query(), 's')
            ->join('locations', 'locations.id', 's.location_id')
            ->where('locations.agent_id', $this->actor()->agent_id)
            ->whereIn('s.batch_id', $batches->keys())
            ->pluck('s.quantity', 's.batch_id');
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
            } elseif ($item->type !== ItemType::Product) {
                $this->break($validator, "lines.{$index}.item_id", ErrorCode::ItemTypeNotAllowedHere);
            } elseif ($item->currentPrice === null) {
                $validator->errors()->add("lines.{$index}.item_id", __('validation.no_current_price'));
            }

            if (! $valid('batch_id')) {
                continue;
            }

            $batch = $batches->get((int) $line['batch_id']);

            if ($batch === null || $batch->item_id !== $item->id) {
                $this->unknown($validator, "lines.{$index}.batch_id", 'batch_id');

                continue;
            }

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

            if ($valid('quantity') && (int) $line['quantity'] > (int) $available->get($batch->id, 0)) {
                $this->break($validator, "lines.{$index}.quantity", ErrorCode::InsufficientStock);
            }
        }
    }

    private function unknown(Validator $validator, string $field, string $attribute): void
    {
        $validator->errors()->add($field, __('validation.exists', ['attribute' => __("validation.attributes.{$attribute}")]));
    }
}
