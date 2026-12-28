<?php

namespace App\Support;

use App\Enums\IntelType;

/**
 * The form of each kind of market information: the contract's `MarketIntelFields`.
 * The fields are fixed.
 */
final class MarketIntelFields
{
    /**
     * How often a requested product is asked for.
     */
    private const array FREQUENCIES = ['RARE' => 'نادرًا', 'SOMETIMES' => 'أحيانًا', 'OFTEN' => 'كثيرًا'];

    /**
     * @return array<string, array{label: string, fields: list<array<string, mixed>>}>
     */
    public static function all(): array
    {
        $forms = [];

        foreach (IntelType::cases() as $type) {
            $forms[$type->value] = ['label' => $type->label(), 'fields' => self::fieldsOf($type)];
        }

        return $forms;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function fieldsOf(IntelType $type): array
    {
        return match ($type) {
            IntelType::CompetitorPrice => [
                self::text('competitor_brand', 'الشركة المنافسة', 100, required: true),
                self::text('product_name', 'المنتج', 150, required: true),
                self::field('price_syp', 'السعر (ل.س)', 'integer', required: true, min: 0),
                self::text('place', 'المكان', 150),
            ],
            IntelType::NewProduct => [
                self::text('brand', 'الشركة', 100, required: true),
                self::text('product_name', 'المنتج', 150, required: true),
                self::text('details', 'تفاصيل', 1000),
            ],
            IntelType::CompetitorOffer => [
                self::text('competitor_brand', 'الشركة المنافسة', 100, required: true),
                self::text('offer', 'العرض', 500, required: true),
                self::field('valid_until', 'ساري حتى', 'date'),
            ],
            IntelType::RequestedProduct => [
                self::text('product_name', 'المنتج', 150, required: true),
                self::text('requested_by', 'من يطلبه', 150),
                self::field('frequency', 'التكرار', 'select', options: self::frequencies()),
            ],
            IntelType::StagnantProduct => [
                self::field('item_id', 'المنتج من أصنافنا', 'item'),
                self::text('product_name', 'المنتج', 150, required: true),
                self::text('place', 'المكان', 150),
                self::text('details', 'تفاصيل', 1000),
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function text(string $key, string $label, int $maxLength, bool $required = false): array
    {
        return self::field($key, $label, 'text', $required, $maxLength);
    }

    /**
     * @param  ?list<array{value: string, label: string}>  $options
     * @return array<string, mixed>
     */
    private static function field(string $key, string $label, string $type, bool $required = false, ?int $maxLength = null, ?int $min = null, ?array $options = null): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, 'required' => $required, 'max_length' => $maxLength, 'min' => $min, 'options' => $options];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function frequencies(): array
    {
        $options = [];

        foreach (self::FREQUENCIES as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }
}
