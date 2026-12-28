<?php

namespace App\Http\Requests\Users;

use App\Enums\Department;
use App\Enums\ErrorCode;
use App\Enums\UploadPurpose;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Http\Requests\Auth\RequestOtpRequest;
use App\Models\Role;
use App\Models\User;
use App\Rules\UploadedFor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The contract's `UserInput`. A PATCH may send only the fields that change:
 * the rules between fields then read the others from the account.
 */
class SaveUserRequest extends FormRequest
{
    /**
     * The account in the URL, or a new one.
     */
    public function account(): User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : new User;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $required = $this->account()->exists ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$required, 'string', 'max:100'],
            'type' => [...$required, Rule::enum(UserType::class)],
            'role_id' => [...$required, 'integer', Rule::exists(Role::class, 'id')],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:'.RequestOtpRequest::PHONE_PATTERN],
            'department' => ['nullable', Rule::enum(Department::class)],
            'is_department_head' => ['boolean'],
            'manager_id' => ['nullable', 'integer', 'exists:users,id'],
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'governorate_ids' => ['array'],
            'governorate_ids.*' => ['integer', 'distinct', 'exists:governorates,id'],
            'photo_upload_id' => ['nullable', 'uuid', new UploadedFor(UploadPurpose::UserPhoto, $this->account()->photo_upload_id)],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $signInField = $this->resulting('type') === UserType::Rep->value ? 'phone' : 'email';

            foreach ([$signInField, ...($this->boolean('is_department_head', $this->account()->is_department_head) ? ['department'] : [])] as $field) {
                if ($this->resulting($field) === null) {
                    $validator->errors()->add($field, __('validation.required', ['attribute' => __('validation.attributes.'.$field)]));
                }
            }

            if ($this->managesTheirManager()) {
                $validator->errors()->add('manager_id', __('validation.custom.manager_id.loop'));
            }
        }];
    }

    /**
     * @throws ApiException When the role is made for the other platform.
     */
    protected function passedValidation(): void
    {
        $role = $this->has('role_id') ? Role::query()->findOrFail($this->integer('role_id')) : $this->account()->roles->first();

        if ($role instanceof Role && $role->platform->value !== $this->resulting('type')) {
            throw ApiException::forField(ErrorCode::RolePlatformMismatch, 'type');
        }
    }

    /**
     * A field as it will be stored.
     */
    private function resulting(string $field): mixed
    {
        return $this->has($field) ? $this->input($field) : ($this->account()->getAttributes()[$field] ?? null);
    }

    /**
     * Whether the chain of managers leads back to the account.
     */
    private function managesTheirManager(): bool
    {
        $account = $this->account();
        $managerId = $this->input('manager_id');

        if (! $account->exists || $managerId === null) {
            return false;
        }

        $passed = [];

        for ($id = (int) $managerId; $id !== 0 && ! in_array($id, $passed, true); $id = (int) User::query()->whereKey($id)->value('manager_id')) {
            if ($id === $account->id) {
                return true;
            }

            $passed[] = $id;
        }

        return false;
    }
}
