<?php

namespace App\Http\Requests\Stock;

use App\Enums\LocationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListLocationsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => [Rule::enum(LocationType::class)],
            'q' => ['nullable', 'string', 'max:100'],
            'is_active' => ['in:true,false,1,0'],
        ];
    }
}
