<?php

namespace App\Http\Requests\Disputes;

use App\Models\Customer;
use App\Models\Delivery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDisputeRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'delivery_id' => ['nullable', 'integer', Rule::exists(Delivery::class, 'id')],
            'customer_id' => ['nullable', 'integer', Rule::exists(Customer::class, 'id')],
        ];
    }
}
