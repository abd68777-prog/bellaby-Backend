<?php

namespace App\Http\Requests\Items;

use Illuminate\Foundation\Http\FormRequest;

class StorePricePeriodRequest extends FormRequest
{
    /**
     * The contract's `Money`, without a sign.
     */
    public const string AMOUNT_PATTERN = '/^[0-9]{1,10}\.[0-9]{2}$/';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:'.self::AMOUNT_PATTERN],
            'starts_on' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
