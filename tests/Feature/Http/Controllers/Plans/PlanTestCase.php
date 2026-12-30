<?php

namespace Tests\Feature\Http\Controllers\Plans;

use App\Actions\SavePlan;
use App\Enums\Department;
use App\Enums\ItemType;
use App\Enums\ListKey;
use App\Enums\PlanMetric;
use App\Enums\SystemRole;
use App\Models\Item;
use App\Models\ListEntry;
use App\Models\MonthlyPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Feature\Http\Controllers\Scoring\ScoringTestCase;

/**
 * Today is Wednesday 2027-03-10. Plans are made as an approved report makes
 * them.
 */
abstract class PlanTestCase extends ScoringTestCase
{
    protected const string PLANS = '/api/v1/plans';

    protected const string THIS_MONTH = '2027-03';

    protected User $salesManager;

    protected User $scientificManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->salesManager = $this->person(SystemRole::SalesManager, 'سعاد', ['department' => Department::Sales, 'is_department_head' => true]);
        $this->scientificManager = $this->person(SystemRole::ScientificManager, 'لينا', ['department' => Department::ScientificOffice, 'is_department_head' => true]);
    }

    /**
     * @param  list<array<string, mixed>>  $targets
     */
    protected function plan(Department $department, array $targets, string $month = self::THIS_MONTH): MonthlyPlan
    {
        return app(SavePlan::class)->create($department, $month, $targets, $this->executive, CarbonImmutable::parse('2027-02-27 09:00:00'));
    }

    /**
     * @param  array<string, int>  $dimensions
     * @return array<string, mixed>
     */
    protected function target(PlanMetric $metric, int|string $target, array $dimensions = []): array
    {
        return ['type' => $metric->type()->value, 'metric' => $metric->value, 'target' => $target, ...$dimensions];
    }

    protected function item(string $name, ItemType $type = ItemType::Product): Item
    {
        return Item::factory()->create(['name' => $name, 'type' => $type]);
    }

    protected function entry(ListKey $list, string $name): ListEntry
    {
        return ListEntry::factory()->create(['list_key' => $list, 'name' => $name]);
    }
}
