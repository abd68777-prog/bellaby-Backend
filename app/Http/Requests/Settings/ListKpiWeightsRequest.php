<?php

namespace App\Http\Requests\Settings;

use App\Enums\SystemRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListKpiWeightsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'role_key' => [Rule::enum(SystemRole::class)->only(SystemRole::rated())],
            'month' => ['date_format:Y-m'],
        ];
    }

    /**
     * @return list<SystemRole>
     */
    public function roles(): array
    {
        $role = $this->safe()->enum('role_key', SystemRole::class);

        return $role === null ? SystemRole::rated() : [$role];
    }
}
