<?php

namespace App\Http\Requests\VisitPoints;

use Illuminate\Foundation\Http\FormRequest;

class MergeVisitPointsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'keep_id' => ['required', 'integer'],
            'merge_id' => ['required', 'integer', 'different:keep_id'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
