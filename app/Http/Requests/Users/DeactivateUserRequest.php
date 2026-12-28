<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DeactivateUserRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $user = $this->route('user');

            // Whoever closes their own account cannot open it again.
            if ($user instanceof User && $user->is($this->user())) {
                $validator->errors()->add('reason', __('validation.custom.reason.own_account'));
            }
        }];
    }
}
