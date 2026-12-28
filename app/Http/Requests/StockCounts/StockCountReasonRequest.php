<?php

namespace App\Http\Requests\StockCounts;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Why a count is sent back or cancelled.
 */
class StockCountReasonRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
