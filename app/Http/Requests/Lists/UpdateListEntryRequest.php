<?php

namespace App\Http\Requests\Lists;

use App\Models\ListEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateListEntryRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $unique = Rule::unique(ListEntry::class, 'name')->where('list_key', $this->route('key'))->ignore($this->route('entry'));

        return [
            'name' => ['sometimes', 'required', 'string', 'max:150', $unique],
            'order' => ['sometimes', 'required', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * @return array{name?: string, order?: int, is_active?: bool}
     */
    public function changes(): array
    {
        $changes = $this->validated();

        if (isset($changes['order'])) {
            $changes['order'] = (int) $changes['order'];
        }

        if (isset($changes['is_active'])) {
            $changes['is_active'] = (bool) $changes['is_active'];
        }

        return $changes;
    }
}
