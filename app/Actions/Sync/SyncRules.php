<?php

namespace App\Actions\Sync;

use App\Enums\ListKey;
use App\Models\ListEntry;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The checks the records of a push share.
 */
final class SyncRules
{
    /**
     * A moment by the phone's clock, within what the database holds.
     */
    public const array MOMENT = ['date', 'after:2000-01-01', 'before:2037-01-01'];

    /**
     * @param  array<string, mixed>  $record
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $names  Of fields the language files do not name.
     * @return array<string, mixed> What the rules name.
     *
     * @throws ValidationException
     */
    public static function check(array $record, array $rules, array $names = []): array
    {
        return Validator::make($record, $rules, attributes: $names)->validate();
    }

    /**
     * A `GeoPoint`, always or only where there is one.
     *
     * @return array<string, list<string>>
     */
    public static function location(string $field, bool $required = true): array
    {
        $present = $required ? 'required' : "required_with:{$field}";

        return [
            $field => [$required ? 'required' : 'nullable', 'array'],
            "{$field}.lat" => [$present, 'numeric', 'between:-90,90'],
            "{$field}.lng" => [$present, 'numeric', 'between:-180,180'],
            "{$field}.accuracy_m" => [$present, 'numeric', 'between:0,999999'],
            "{$field}.is_mock" => ['nullable', 'boolean'],
        ];
    }

    /**
     * An entry of a list. One switched off since the phone last looked still counts.
     */
    public static function entryOf(ListKey $list): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($list): void {
            if (ListEntry::query()->whereKey($value)->where('list_key', $list)->doesntExist()) {
                $fail('validation.exists')->translate();
            }
        };
    }

    public static function moment(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value)->utc();
    }

    /**
     * @throws ValidationException
     */
    public static function refuse(string $field): never
    {
        $name = __('validation.attributes.'.Str::afterLast($field, '.'));

        throw ValidationException::withMessages([$field => __('validation.exists', ['attribute' => $name])]);
    }
}
