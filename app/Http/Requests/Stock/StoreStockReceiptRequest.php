<?php

namespace App\Http\Requests\Stock;

use App\Enums\BatchStatus;
use App\Enums\ErrorCode;
use App\Enums\LocationType;
use App\Enums\SettingGroup;
use App\Exceptions\ApiException;
use App\Models\Batch;
use App\Models\Item;
use App\Models\Location;
use App\Models\Setting;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Every broken rule comes back at once, those of the fields' shape and the
 * business ones together.
 */
class StoreStockReceiptRequest extends FormRequest
{
    private const int MAX_LATE_DAYS = 7;

    /**
     * @var list<ErrorCode> The business rules broken, one per message added.
     */
    private array $broken = [];

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $today = app(BusinessCalendar::class)->today();
        $earliest = CarbonImmutable::parse($today)->subDays(self::MAX_LATE_DAYS)->format('Y-m-d');

        return [
            'location_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'confirm_near_expiry' => ['boolean'],
            'received_on' => ['date_format:Y-m-d', "after_or_equal:{$earliest}", "before_or_equal:{$today}"],
            'lines' => ['required', 'array', 'list', 'min:1'],
            'lines.*' => ['array'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.batch_no' => ['required', 'string', 'max:50'],
            'lines.*.expiry_date' => ['required', 'date_format:Y-m-d'],
            // Keeps sums of quantities inside the columns.
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [$this->checkLocation(...), $this->checkLines(...)];
    }

    protected function failedValidation(Validator $validator): void
    {
        $errors = $validator->errors();

        throw new ApiException($this->errorCodeFor($errors->count()), $errors->toArray());
    }

    /**
     * A plain mistake comes first. A missing confirmation is named only when it
     * is all that is wrong, or the client would ask for one in vain.
     */
    private function errorCodeFor(int $messages): ErrorCode
    {
        if ($messages > count($this->broken)) {
            return ErrorCode::ValidationFailed;
        }

        foreach ([ErrorCode::BatchExpiryMismatch, ErrorCode::BatchExpired, ErrorCode::BatchSuspended] as $errorCode) {
            if (in_array($errorCode, $this->broken, true)) {
                return $errorCode;
            }
        }

        return ErrorCode::NearExpiryConfirmationRequired;
    }

    private function checkLocation(Validator $validator): void
    {
        if ($validator->errors()->has('location_id')) {
            return;
        }

        $isWarehouse = Location::query()
            ->visibleTo($this->user())
            ->where(['type' => LocationType::Warehouse, 'is_active' => true])
            ->whereKey((int) $this->input('location_id'))
            ->exists();

        if (! $isWarehouse) {
            $validator->errors()->add('location_id', __('validation.exists', ['attribute' => __('validation.attributes.location_id')]));
        }
    }

    private function checkLines(Validator $validator): void
    {
        $lines = $this->input('lines');

        if (! is_array($lines) || ! array_is_list($lines)) {
            return;
        }

        $calendar = app(BusinessCalendar::class);
        $today = $calendar->today();
        $alertDays = (int) Setting::valuesOf(SettingGroup::General)['expiry_alert_days'];
        $nearUntil = CarbonImmutable::parse($today)->addDays($alertDays)->format('Y-m-d');
        $items = Item::query()->findMany(array_filter(array_column(array_filter($lines, 'is_array'), 'item_id'), 'is_numeric'))->keyBy('id');
        $seen = [];

        foreach ($lines as $index => $line) {
            $valid = fn (string $field): bool => is_array($line) && ! $validator->errors()->has("lines.{$index}.{$field}");

            if (! $valid('item_id')) {
                continue;
            }

            $item = $items->get((int) $line['item_id']);

            if ($item === null || ! $item->is_active) {
                $validator->errors()->add("lines.{$index}.item_id", $item === null
                    ? __('validation.exists', ['attribute' => __('validation.attributes.item_id')])
                    : ErrorCode::ItemInactive->message());

                continue;
            }

            $batch = null;

            if ($valid('batch_no')) {
                $key = $item->id.'|'.mb_strtolower($line['batch_no']);

                if (isset($seen[$key])) {
                    $validator->errors()->add("lines.{$index}.batch_no", __('validation.duplicate_line'));
                }

                $seen[$key] = true;
                $batch = Batch::query()->where(['item_id' => $item->id, 'batch_no' => $line['batch_no']])->first();

                if ($batch?->status === BatchStatus::Suspended) {
                    $this->break($validator, "lines.{$index}.batch_no", ErrorCode::BatchSuspended);
                }
            }

            if (! $valid('expiry_date')) {
                continue;
            }

            $expiry = $line['expiry_date'];
            $field = "lines.{$index}.expiry_date";

            if ($batch !== null && $batch->expiry_date !== $expiry) {
                // The date as typed is wrong, so nothing else is said about it.
                $this->break($validator, $field, ErrorCode::BatchExpiryMismatch);
            } elseif ($expiry < $today) {
                $this->break($validator, $field, ErrorCode::BatchExpired);
            } elseif ($expiry <= $nearUntil && ! $this->boolean('confirm_near_expiry')) {
                $this->break($validator, $field, ErrorCode::NearExpiryConfirmationRequired);
            }
        }
    }

    private function break(Validator $validator, string $field, ErrorCode $errorCode): void
    {
        $validator->errors()->add($field, $errorCode->message());
        $this->broken[] = $errorCode;
    }
}
