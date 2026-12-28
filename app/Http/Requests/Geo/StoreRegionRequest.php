<?php

namespace App\Http\Requests\Geo;

use App\Enums\RegionClass;
use App\Models\Country;
use App\Models\Region;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRegionRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'country_id' => ['required', 'integer', Rule::exists(Country::class, 'id')],
            'name' => ['required', 'string', 'max:100', Rule::unique(Region::class, 'name')->where('country_id', $this->integer('country_id'))],
            'class' => ['required', Rule::enum(RegionClass::class)],
        ];
    }
}
