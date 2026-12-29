<?php

namespace App\Http\Requests\Leaves;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The shape of a request. Its rules are in `App\Actions\SaveLeave`, which the
 * app's sync goes through too.
 */
class StoreLeaveRequest extends FormRequest
{
    /**
     * Agents are not employees.
     */
    public function authorize(): bool
    {
        return $this->actor()->agent_id === null;
    }

    public function actor(): User
    {
        /** @var User */
        return $this->user();
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
