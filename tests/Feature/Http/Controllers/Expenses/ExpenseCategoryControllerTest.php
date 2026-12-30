<?php

namespace Tests\Feature\Http\Controllers\Expenses;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\ExpenseCategory;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Http\Controllers\Scoring\ScoringTestCase;

class ExpenseCategoryControllerTest extends ScoringTestCase
{
    private const string CATEGORIES = '/api/v1/expense-categories';

    public function test_the_routes_are_closed_to_others(): void
    {
        $url = self::CATEGORIES.'/'.$this->transport()->id;
        Auth::forgetGuards();
        $this->getJson(self::CATEGORIES)->assertUnauthorized();
        $this->postJson(self::CATEGORIES)->assertUnauthorized();
        $this->patchJson($url)->assertUnauthorized();

        $this->signIn($this->person(SystemRole::Accounting, 'هبة'));
        $this->getJson(self::CATEGORIES)->assertOk();
        $this->postJson(self::CATEGORIES, ['name' => 'إيجار'])->assertForbidden();
        $this->patchJson($url, ['is_active' => false])->assertForbidden();

        $this->signIn($this->person(SystemRole::SalesManager, 'ليث'));
        $this->getJson(self::CATEGORIES)->assertForbidden();
    }

    public function test_the_two_of_the_system_come_first_and_those_not_active_are_shown(): void
    {
        ExpenseCategory::factory()->create(['name' => 'إيجار', 'is_active' => false]);

        $data = $this->getJson(self::CATEGORIES)->assertOk()->json('data');

        $this->assertSame([['عينات ومواد', 'COMPUTED', true, true], ['المواصلات', 'ENTERED', true, true], ['إيجار', 'ENTERED', false, false]], array_map(
            fn (array $category): array => [$category['name'], $category['kind'], $category['is_active'], $category['is_system']],
            $data,
        ));
    }

    public function test_a_new_one_is_entered_from_its_month_on(): void
    {
        $id = $this->postJson(self::CATEGORIES, ['name' => 'إيجار', 'kind' => 'COMPUTED'])->assertCreated()
            ->assertJsonPath('data.kind', 'ENTERED')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.is_active', true)
            ->json('data.id');

        $this->assertDatabaseHas('expense_categories', ['id' => $id, 'first_month' => '2027-03']);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::ExpenseCategoryCreate, 'entity_id' => $id, 'user_id' => $this->executive->id]);
        $this->getJson('/api/v1/budgets/2027-02')->assertOk()->assertJsonCount(2, 'data.lines');
        $this->getJson('/api/v1/budgets/2027-03')->assertOk()->assertJsonCount(3, 'data.lines');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidNames')]
    public function test_a_name_is_needed_once(array $input): void
    {
        $this->postJson(self::CATEGORIES, $input)->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidNames(): array
    {
        return [
            'missing' => [[]],
            'taken' => [['name' => 'المواصلات']],
            'too long' => [['name' => str_repeat('ا', 151)]],
        ];
    }

    public function test_one_is_renamed_and_put_aside(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'إيجار']);
        $url = self::CATEGORIES."/{$category->id}";

        $this->patchJson($url, ['name' => 'إيجار المكتب', 'is_active' => false])->assertOk()
            ->assertJsonPath('data.name', 'إيجار المكتب')
            ->assertJsonPath('data.is_active', false);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::ExpenseCategoryUpdate, 'entity_id' => $category->id]);

        // Its own name again changes nothing.
        $this->patchJson($url, ['name' => 'إيجار المكتب'])->assertOk();
        $this->assertDatabaseCount('audit_logs', 1);
        $this->patchJson($url, ['name' => 'المواصلات'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson(self::CATEGORIES.'/999999', ['name' => 'آخر'])->assertNotFound();
    }

    public function test_those_of_the_system_do_not_change(): void
    {
        $url = self::CATEGORIES.'/'.$this->transport()->id;

        $this->patchJson($url, ['name' => 'نقل'])->assertConflict()->assertJsonPath('code', 'system_entry_locked');
        $this->patchJson($url, ['is_active' => false])->assertConflict()->assertJsonPath('code', 'system_entry_locked');
        $this->patchJson($url, ['is_active' => true])->assertOk();
    }
}
