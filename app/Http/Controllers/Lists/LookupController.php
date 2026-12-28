<?php

namespace App\Http\Controllers\Lists;

use App\Enums\Department;
use App\Enums\ListKey;
use App\Enums\RatingScale;
use App\Http\Controllers\Controller;
use App\Http\Resources\ListEntryResource;
use App\Models\ListEntry;
use App\Support\MarketIntelFields;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/**
 * Every reference list at once, for the forms of the web and the app.
 */
class LookupController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $entries = ListEntry::query()->where('is_active', true)->orderBy('position')->orderBy('id')->get()
            ->groupBy(fn (ListEntry $entry): string => $entry->list_key->value);

        $lists = [];

        foreach (ListKey::cases() as $key) {
            $lists[$key->value] = ListEntryResource::collection($entries->get($key->value, new Collection));
        }

        return new JsonResponse(['data' => [
            // The countries and regions have no tables yet (BE-16).
            'geo' => ['countries' => []],
            'departments' => Department::options(),
            ...$lists,
            // Nor do the expense categories (BE-47).
            'expense_categories' => [],
            'rating_scale' => array_map(
                fn (RatingScale $rating): array => ['value' => (int) $rating->value, 'label' => $rating->label()],
                RatingScale::cases(),
            ),
            'enum_labels' => $this->enumLabels(),
            'market_intel_fields' => MarketIntelFields::all(),
            'list_keys' => ListKey::options(),
        ]]);
    }

    /**
     * @return array<string, list<array{value: string, label: string}>>
     */
    private function enumLabels(): array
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
