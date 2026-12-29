<?php

namespace App\Http\Requests\Mobile;

use App\Support\AppRelease;
use Illuminate\Foundation\Http\FormRequest;

class ShowAppConfigRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'app_version' => ['required', 'string', 'regex:'.AppRelease::VERSION_PATTERN],
        ];
    }
}
