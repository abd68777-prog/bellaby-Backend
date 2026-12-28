<?php

namespace Tests\Feature\Http\Controllers\Lists;

use App\Enums\AuditAction;
use App\Enums\ListKey;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\ListEntry;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ListEntryControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/lists/specialties';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
    }

    private function add(string $name, ?int $order = null): int
    {
        return $this->postJson(self::URL, array_filter(['name' => $name, 'order' => $order]))->assertCreated()->json('data.id');
    }

    /**
     * @return array<string, int>
     */
    private function orders(): array
    {
        return ListEntry::query()->where('list_key', ListKey::Specialties)->orderBy('position')->pluck('position', 'name')->all();
    }

    private function recall(): ListEntry
    {
        return ListEntry::query()->where(['list_key' => ListKey::ReturnReasons, 'system_key' => 'BATCH_RECALL'])->sole();
    }

    public function test_anyone_on_the_web_reads_a_list_and_only_lists_manage_changes_it(): void
    {
        $entry = ListEntry::factory()->create();
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');

        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data');
        $this->postJson(self::URL, ['name' => 'x'])->assertForbidden();
        $this->patchJson(self::URL."/{$entry->id}", ['name' => 'x'])->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL, ['name' => 'x'])->assertUnauthorized();
        $this->patchJson(self::URL."/{$entry->id}", ['name' => 'x'])->assertUnauthorized();
    }

    public function test_the_system_reason_is_there_from_the_start(): void
    {
        $this->getJson('/api/v1/lists/agent_return_reasons')->assertOk()
            ->assertJsonPath('data.0.name', 'سحب دفعة')
            ->assertJsonPath('data.0.is_system', true)
            ->assertJsonPath('data.0.system_key', 'BATCH_RECALL');
    }

    public function test_the_inactive_are_listed_on_request_only(): void
    {
        ListEntry::factory()->create(['name' => 'b', 'position' => 2, 'is_active' => false]);
        ListEntry::factory()->create(['name' => 'a', 'position' => 1]);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.name', ['a']);
        $this->getJson(self::URL.'?include_inactive=true')->assertOk()->assertJsonPath('data.*.name', ['a', 'b']);
    }

    public function test_a_value_is_added_at_the_end_or_at_its_place_and_logged(): void
    {
        $this->add('قلبية');
        $this->add('أطفال');
        $id = $this->add('نسائية', 2);
        $this->add('عظمية', 99);

        $this->assertSame(['قلبية' => 1, 'نسائية' => 2, 'أطفال' => 3, 'عظمية' => 4], $this->orders());
        $log = AuditLog::query()->where('entity_id', $id)->sole();
        $this->assertSame(AuditAction::ListValueCreate, $log->action);
        $this->assertSame(2, $log->after['order'] ?? null);
    }

    public function test_moving_a_value_renumbers_the_rest(): void
    {
        $this->add('a');
        $this->add('b');
        $id = $this->add('c');

        $this->patchJson(self::URL."/{$id}", ['order' => 1])->assertOk()->assertJsonPath('data.order', 1);
        $this->assertSame(['c' => 1, 'a' => 2, 'b' => 3], $this->orders());
        $this->patchJson(self::URL."/{$id}", ['order' => 50])->assertOk()->assertJsonPath('data.order', 3);
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $this->orders());
    }

    public function test_a_value_is_renamed_and_deactivated_and_the_log_keeps_it(): void
    {
        $id = $this->add('a');

        $this->patchJson(self::URL."/{$id}", ['name' => 'b', 'is_active' => false])->assertOk()
            ->assertJsonPath('data.name', 'b')
            ->assertJsonPath('data.is_active', false);
        // The same again changes nothing.
        $this->patchJson(self::URL."/{$id}", ['name' => 'b', 'order' => 1])->assertOk();

        $log = AuditLog::query()->where('action', AuditAction::ListValueUpdate)->sole();
        $this->assertSame(['name' => 'a', 'is_active' => true], $log->before);
        $this->assertSame(['name' => 'b', 'is_active' => false], $log->after);
    }

    public function test_a_system_value_moves_but_keeps_its_name_and_state_with_a_409(): void
    {
        $url = '/api/v1/lists/return_reasons/'.$this->recall()->id;
        $this->postJson('/api/v1/lists/return_reasons', ['name' => 'تلف العبوة', 'order' => 1])->assertCreated();

        foreach ([['name' => 'غيره'], ['is_active' => false]] as $change) {
            $this->patchJson($url, $change)->assertConflict()->assertJsonPath('code', 'system_entry_locked');
        }

        $this->patchJson($url, ['name' => 'سحب دفعة', 'order' => 1])->assertOk()->assertJsonPath('data.order', 1);
        $this->assertTrue($this->recall()->is_active);
    }

    public function test_a_name_is_used_once_in_a_list_with_a_422(): void
    {
        $this->add('a');
        $id = $this->add('b');

        $this->postJson(self::URL, ['name' => 'a'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/lists/visit_purposes', ['name' => 'a'])->assertCreated();
        // The contract names no 422 for a change.
        $this->withoutContractCheck();
        $this->patchJson(self::URL."/{$id}", ['name' => 'a'])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_wrong_input_receives_a_422_and_an_unknown_list_or_value_a_404(): void
    {
        $this->postJson(self::URL, ['name' => str_repeat('x', 151), 'order' => 0])->assertUnprocessable()->assertJsonValidationErrors(['name', 'order']);
        $this->postJson(self::URL)->assertUnprocessable();

        $this->withoutContractCheck();
        $this->getJson('/api/v1/lists/colors')->assertNotFound();
        $this->patchJson(self::URL.'/999999', ['name' => 'x'])->assertNotFound();
        // A value of another list.
        $this->patchJson(self::URL.'/'.$this->recall()->id, ['name' => 'x'])->assertNotFound();
    }
}
