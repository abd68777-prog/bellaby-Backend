<?php

namespace App\Http\Resources;

use App\Models\Country;
use App\Models\Governorate;
use App\Models\Region;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `GeoTree`.
 *
 * @property Collection<int, Country> $resource
 */
class GeoTreeResource extends JsonResource
{
    /**
     * The whole tree as it is now. Everyone signed in sees all of it: data
     * scopes apply to the records, not to the names of the places.
     */
    public static function current(): self
    {
        return new self(Country::query()->with('regions.governorates')->orderBy('id')->get());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'countries' => $this->resource->map(fn (Country $country): array => [
                'id' => $country->id,
                'name' => $country->name,
                'regions' => $country->regions->map(fn (Region $region): array => [
                    'id' => $region->id,
                    'name' => $region->name,
                    'class' => $region->class->value,
                    'governorates' => $region->governorates->map(fn (Governorate $governorate): array => $governorate->only(['id', 'name']))->all(),
                ])->all(),
            ])->all(),
        ];
    }
}
