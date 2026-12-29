<?php

namespace App\Http\Requests\Agents;

use App\Http\Requests\Auth\RequestOtpRequest;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The contract's `CustomerInput`, for a new customer and for changes to one.
 * Only an agency's account keeps customers.
 */
class SaveCustomerRequest extends FormRequest
{
    private ?Customer $customer = null;

    public function authorize(): bool
    {
        return $this->actor()->agent_id !== null;
    }

    public function customer(): Customer
    {
        return $this->customer ??= Customer::query()->visibleTo($this->actor())->findOrFail((int) $this->route('id'));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        // Another agent's customer is a 404 before anything is said about it.
        $current = $this->isMethod('patch') ? $this->customer()->governorate_id : null;

        $required = $this->isMethod('post') ? ['required'] : ['sometimes', 'required'];
        // A customer may stay where it is after the agency left the governorate.
        $governorateIds = array_filter([...$this->actor()->agent?->governorates->modelKeys() ?? [], $current]);

        return [
            'name' => [...$required, 'string', 'max:150'],
            'governorate_id' => [...$required, 'integer', Rule::in($governorateIds)],
            'phone' => [...$required, 'string', 'regex:'.RequestOtpRequest::PHONE_PATTERN],
            'address' => [...$required, 'string', 'max:500'],
            'link_visit_point_id' => ['nullable', 'integer'],
        ];
    }

    private function actor(): User
    {
        /** @var User */
        return $this->user();
    }
}
