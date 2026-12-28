<?php

namespace App\Http\Requests\Batches;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Why a batch is suspended, or why the suspension is lifted.
 */
class RecallReasonRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
