<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The contract's `SiteSettings`. A field left out stays as it is.
 */
class UpdateSiteSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'breastfeeding_notice' => ['sometimes', 'required', 'string', 'max:2000'],
            'company_name' => ['sometimes', 'required', 'string', 'max:150'],
        ];
    }
}
