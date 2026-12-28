<?php

namespace App\Http\Requests\Geo;

use App\Enums\RegionClass;
use App\Models\Region;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRegionRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $region = $this->route('region');
        assert($region instanceof Region);

        return [
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique(Region::class, 'name')->where('country_id', $region->country_id)->ignore($region)],
            'class' => ['sometimes', 'required', Rule::enum(RegionClass::class)],
        ];
    }
}
