<?php

namespace App\Http\Requests\Geo;

use App\Models\Governorate;
use App\Models\Region;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGovernorateRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'region_id' => ['required', 'integer', Rule::exists(Region::class, 'id')],
            'name' => ['required', 'string', 'max:100', Rule::unique(Governorate::class, 'name')],
        ];
    }
}
