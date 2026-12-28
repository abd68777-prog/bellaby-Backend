<?php

namespace App\Http\Requests\Settings;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The contract's `AppVersionSettings`.
 */
class UpdateAppVersionRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $version = ['required', 'string', 'max:20', 'regex:/\A[0-9]+\.[0-9]+\.[0-9]+\z/'];

        return [
            'min_app_version' => $version,
            'latest_app_version' => $version,
            'apk_url' => ['required', 'string', 'max:2048', 'url:https'],
        ];
    }

    /**
     * @throws ApiException When the lowest allowed version was never released.
     */
    protected function passedValidation(): void
    {
        if (version_compare($this->string('min_app_version'), $this->string('latest_app_version'), '>')) {
            throw ApiException::forField(ErrorCode::MinAboveLatest, 'min_app_version');
        }
    }
}
