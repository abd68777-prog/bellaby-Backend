<?php

namespace App\Http\Requests\CustomerReturns;

use App\Enums\BatchStatus;
use App\Enums\ListKey;
use App\Enums\UploadPurpose;
use App\Models\DeliveryLine;
use App\Models\ListEntry;
use App\Models\User;
use App\Rules\UploadedFor;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Only an agency's account reports returns, of its own deliveries.
 */
class StoreCustomerReturnRequest extends FormRequest
{
    private const int MAX_PHOTOS = 3;

    public function authorize(): bool
    {
        return $this->actor()->agent_id !== null;
    }

    public function actor(): User
    {
        /** @var User */
        return $this->user();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'delivery_line_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
            'attachments' => ['nullable', 'array', 'list', 'max:'.self::MAX_PHOTOS],
            'attachments.*' => [
                'bail', 'uuid', 'distinct', new UploadedFor(UploadPurpose::DamagePhoto),
                Rule::unique('customer_return_attachments', 'upload_id'), Rule::unique('damage_report_attachments', 'upload_id'),
            ],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [$this->check(...)];
    }

    private function check(Validator $validator): void
    {
        if ($validator->errors()->hasAny(['delivery_line_id', 'reason_id'])) {
            return;
        }

        $line = DeliveryLine::query()
            ->with('batch')
            ->whereKey((int) $this->input('delivery_line_id'))
            ->whereHas('delivery', fn (Builder $deliveries) => $deliveries->where('agent_id', $this->actor()->agent_id))
            ->first();

        if ($line === null) {
            $this->unknown($validator, 'delivery_line_id');

            return;
        }

        // For a suspended batch the server picks the reason itself.
        if ($line->batch->status === BatchStatus::Suspended) {
            return;
        }

        $isUsable = ListEntry::query()
            ->whereKey((int) $this->input('reason_id'))
            ->where(['list_key' => ListKey::ReturnReasons, 'is_active' => true])
            ->whereNull('system_key')
            ->exists();

        if (! $isUsable) {
            $this->unknown($validator, 'reason_id');
        }
    }

    private function unknown(Validator $validator, string $field): void
    {
        $validator->errors()->add($field, __('validation.exists', ['attribute' => __("validation.attributes.{$field}")]));
    }
}
