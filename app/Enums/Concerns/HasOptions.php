<?php

namespace App\Enums\Concerns;

trait HasOptions
{
    abstract public function label(): string;

    /**
     * The enum as the contract's EnumOption list.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case): array => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
