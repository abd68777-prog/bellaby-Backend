<?php

namespace App\Actions\Sync;

use App\Enums\IntelType;
use App\Models\MarketIntel;
use App\Support\MarketIntelFields;
use Illuminate\Validation\Rule;

/**
 * Something learned about the market, in the form of its type.
 */
final readonly class MarketIntelSync implements SyncHandler
{
    public function references(array $record): array
    {
        return [];
    }

    public function handle(SyncContext $context, array $record): SyncOutcome
    {
        $existing = MarketIntel::query()->where('client_uuid', $record['client_uuid'])->first();

        if ($existing !== null) {
            return $existing->rep_id === $context->rep->id
                ? SyncOutcome::duplicate($existing->id)
                : SyncRules::refuse('client_uuid');
        }

        $head = SyncRules::check($record, [
            'type' => ['required', Rule::enum(IntelType::class)],
            'fields' => ['required', 'array'],
            'reported_at' => ['required', ...SyncRules::MOMENT],
        ]);

        $intel = MarketIntel::query()->create([
            'client_uuid' => $record['client_uuid'],
            'rep_id' => $context->rep->id,
            'type' => $head['type'],
            'fields' => $this->fields(IntelType::from($head['type']), $record),
            'reported_at' => SyncRules::moment($head['reported_at']),
            'received_at' => now(),
        ]);

        return SyncOutcome::created($intel->id);
    }

    /**
     * The values of the type's own fields; the form has no others.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function fields(IntelType $type, array $record): array
    {
        $rules = [];
        $keys = [];
        $names = [];

        foreach (MarketIntelFields::all()[$type->value]['fields'] as $field) {
            $keys[] = $field['key'];
            $names["fields.{$field['key']}"] = $field['label'];
            $rules["fields.{$field['key']}"] = [
                $field['required'] ? 'required' : 'nullable',
                ...match ($field['type']) {
                    'integer' => ['integer', "min:{$field['min']}"],
                    'date' => ['date_format:Y-m-d'],
                    'select' => [Rule::in(array_column($field['options'], 'value'))],
                    'item' => ['integer', 'exists:items,id'],
                    default => ['string', "max:{$field['max_length']}"],
                },
            ];
        }

        $data = SyncRules::check($record, $rules, $names);

        return array_intersect_key($data['fields'] ?? [], array_flip($keys));
    }
}
