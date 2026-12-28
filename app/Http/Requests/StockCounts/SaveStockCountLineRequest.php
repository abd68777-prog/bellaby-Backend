<?php

namespace App\Http\Requests\StockCounts;

use App\Models\Batch;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Any registered batch of the item: a suspended or expired one is on the shelf too.
 */
class SaveStockCountLineRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'item_id' => ['required', 'integer'],
            'batch_id' => ['required', 'integer'],
            'actual_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('item_id') && ! $validator->errors()->has('batch_id')
                && ! Batch::query()->where('item_id', $this->integer('item_id'))->whereKey($this->integer('batch_id'))->exists()) {
                $validator->errors()->add('batch_id', __('validation.exists', ['attribute' => __('validation.attributes.batch_id')]));
            }
        }];
    }

    public function batch(): Batch
    {
        return Batch::query()->with('item')->findOrFail($this->integer('batch_id'));
    }
}
