<?php

namespace App\Support;

/**
 * The Arabic labels of the contract's enums: its `EnumLabels`.
 */
final class EnumLabels
{
    /**
     * @return array<string, list<array{value: string, label: string}>>
     */
    public static function all(): array
    {
        $enums = [];

        foreach (config()->array('enum_labels') as $name => $labels) {
            foreach ($labels as $value => $label) {
                $enums[$name][] = ['value' => (string) $value, 'label' => $label];
            }
        }

        return $enums;
    }
}
