<?php

namespace App\Http\Requests\DamageReports;

use App\Enums\ErrorCode;
use App\Enums\ListKey;
use App\Enums\LocationType;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Http\Requests\Concerns\ReportsBusinessErrors;
use App\Models\Batch;
use App\Models\ListEntry;
use App\Models\Location;
use App\Models\User;
use App\Rules\UploadedFor;
use App\Support\Stock\Balances;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * An agent reports from their own store, logistics from a warehouse. A
 * suspended or expired batch may be damaged too.
 */
class StoreDamageReportRequest extends FormRequest
{
    use ReportsBusinessErrors;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'location_id' => ['required', 'integer'],
            'reason_id' => ['required', 'integer', Rule::exists(ListEntry::class, 'id')->where('list_key', ListKey::DamageReasons->value)->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:1000'],
            'attachments' => ['nullable', 'array', 'list', 'max:'.UploadPurpose::DamagePhoto->maxFilesPerRecord()],
            'attachments.*' => ['bail', 'uuid', 'distinct', new UploadedFor(UploadPurpose::DamagePhoto), Rule::unique('damage_report_attachments', 'upload_id'), Rule::unique('customer_return_attachments', 'upload_id')],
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
        $location = null;

        if (! $validator->errors()->has('location_id')) {
            /** @var User $user */
            $user = $this->user();
            $isAgent = $user->agent_id !== null || $user->hasRole(SystemRole::Agent);

            $location = Location::query()
                ->visibleTo($user)
                ->where('type', $isAgent ? LocationType::Agent : LocationType::Warehouse)
                ->where('is_active', true)
                ->whereKey((int) $this->input('location_id'))
                ->first();

            if ($location === null) {
                $this->unknown($validator, 'location_id', 'location_id');
            }
        }

        $this->checkLines($validator, $location);
    }

    private function checkLines(Validator $validator, ?Location $location): void
    {
        $lines = $this->input('lines');

        if (! is_array($lines) || ! array_is_list($lines)) {
            return;
        }

        $batches = Batch::query()->findMany(array_filter(array_column(array_filter($lines, 'is_array'), 'batch_id'), 'is_numeric'))->keyBy('id');
        $available = $location === null ? null : DB::query()
            ->fromSub(Balances::query(), 's')
            ->where('location_id', $location->id)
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

            if ($available !== null && $valid('quantity') && (int) $line['quantity'] > max(0, (int) $available->get($batch->id, 0))) {
                $this->break($validator, "lines.{$index}.quantity", ErrorCode::InsufficientStock);
            }
        }
    }

    private function unknown(Validator $validator, string $field, string $attribute): void
    {
        $validator->errors()->add($field, __('validation.exists', ['attribute' => __("validation.attributes.{$attribute}")]));
    }
}
