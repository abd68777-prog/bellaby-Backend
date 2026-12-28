<?php

namespace App\Http\Requests\Lists;

use App\Models\ListEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreListEntryRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150', Rule::unique(ListEntry::class, 'name')->where('list_key', $this->route('key'))],
            'order' => ['integer', 'min:1'],
        ];
    }
}
