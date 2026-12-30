<?php

namespace App\Http\Requests\PublicWebsite;

use App\Enums\SiteMessageType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            // Seven digits or more, with spaces and dashes as the visitor likes.
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?(?:[ -]*[0-9]){7,}[ -]*\z/'],
            'type' => ['required', Rule::enum(SiteMessageType::class)],
            'message' => ['required', 'string', 'max:2000'],
            'captcha_token' => ['required', 'string', 'max:2048'],
        ];
    }

    /**
     * Arabic keyboards write ٠٩٤٤.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => str_replace(mb_str_split('٠١٢٣٤٥٦٧٨٩'), range('0', '9'), $this->input('phone'))]);
        }
    }
}
