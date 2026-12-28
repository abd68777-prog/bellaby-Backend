<?php

namespace App\Http\Requests\Items;

use App\Enums\ItemType;
use App\Enums\Portfolio;
use App\Enums\UploadPurpose;
use App\Models\Item;
use App\Rules\UploadedFor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The contract's `ItemInput`. A PATCH may send only the fields that change:
 * the rules between fields then read the others from the item.
 */
class SaveItemRequest extends FormRequest
{
    /**
     * Fields of `site` and the columns that keep them.
     */
    private const array SITE_COLUMNS = [
        'slug' => 'site_slug',
        'description' => 'site_description',
        'ingredients' => 'site_ingredients',
        'age_range' => 'site_age_range',
        'image_upload_id' => 'image_upload_id',
    ];

    /**
     * The item in the URL, or a new one.
     */
    public function item(): Item
    {
        $item = $this->route('item');

        return $item instanceof Item ? $item : new Item;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $item = $this->item();
        $required = $item->exists ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$required, 'string', 'max:150'],
            'sku' => [...$required, 'string', 'max:50', Rule::unique(Item::class, 'sku')->ignore($item->id)],
            'type' => [...$required, Rule::enum(ItemType::class), ...($item->exists ? [Rule::in([$item->type->value])] : [])],
            'portfolio' => ['nullable', Rule::enum(Portfolio::class)],
            'min_stock' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'is_active' => ['boolean'],
            'show_on_site' => ['boolean'],
            'site' => ['array'],
            'site.slug' => ['nullable', 'string', 'max:100', 'regex:/^[^\s\/?#]+$/u', Rule::unique(Item::class, 'site_slug')->ignore($item->id)],
            'site.description' => ['nullable', 'string', 'max:5000'],
            'site.ingredients' => ['nullable', 'string', 'max:5000'],
            'site.age_range' => ['nullable', 'string', 'max:50'],
            'site.image_upload_id' => ['nullable', 'uuid', new UploadedFor(UploadPurpose::ItemImage, $item->image_upload_id)],
            // The first amount is set with the item only; later ones have their own endpoints.
            ...($item->exists ? [] : [
                'initial_price' => ['nullable', 'array'],
                'initial_price.amount' => ['required_with:initial_price', 'string', 'regex:'.StorePricePeriodRequest::AMOUNT_PATTERN],
            ]),
            'deactivation_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['type' => __('validation.attributes.item_type')];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $item = (clone $this->item())->fill($this->columns());

            if ($item->type !== ItemType::Product) {
                foreach (['portfolio' => $item->portfolio !== null, 'show_on_site' => $item->show_on_site] as $field => $isSet) {
                    if ($isSet) {
                        $validator->errors()->add($field, __('validation.prohibited', ['attribute' => __('validation.attributes.'.$field)]));
                    }
                }
            } elseif ($item->show_on_site) {
                foreach (['slug', 'description', 'image_upload_id'] as $field) {
                    if (blank($item->getAttribute(self::SITE_COLUMNS[$field]))) {
                        $validator->errors()->add("site.{$field}", __('validation.required', ['attribute' => __("validation.attributes.site.{$field}")]));
                    }
                }
            }
        }];
    }

    /**
     * The sent fields as the item's columns. A field of `site` that is left out
     * keeps its value: the response never returns the image's id to send back.
     *
     * @return array<string, mixed>
     */
    public function columns(): array
    {
        $columns = $this->safe()->only(['name', 'sku', 'type', 'portfolio', 'min_stock', 'deactivation_reason']);

        foreach (['is_active', 'show_on_site'] as $field) {
            if ($this->has($field)) {
                $columns[$field] = $this->boolean($field);
            }
        }

        $site = $this->input('site');

        if (is_array($site)) {
            foreach (self::SITE_COLUMNS as $field => $column) {
                if (array_key_exists($field, $site)) {
                    $columns[$column] = $site[$field];
                }
            }
        }

        return $columns;
    }
}
