<?php

namespace App\Http\Requests\Security;

use App\Enums\BlockType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBlockRequest extends FormRequest
{
    /**
     * Phones are blocked through a security event only.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(BlockType::class)->except(BlockType::Phone)],
            'value' => ['required', 'string', ...($this->isForEmail() ? ['email', 'max:255'] : ['max:100'])],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['type' => __('validation.attributes.kind')];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            // Whoever blocks their own email cannot come back to lift it.
            if ($this->isForEmail() && $this->input('value') === $this->user()?->email) {
                $validator->errors()->add('value', __('validation.custom.value.own_email'));
            }
        }];
    }

    public function type(): BlockType
    {
        return BlockType::from($this->validated('type'));
    }

    protected function prepareForValidation(): void
    {
        if ($this->isForEmail() && is_string($this->input('value'))) {
            $this->merge(['value' => Str::lower($this->input('value'))]);
        }
    }

    private function isForEmail(): bool
    {
        return $this->input('type') === BlockType::Email->value;
    }
}
