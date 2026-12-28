<?php

namespace Tests\Feature\Http\Controllers\Security;

use App\Enums\AuditAction;
use App\Enums\BlockType;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Block;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BlockControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/blocks';

    private User $it;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->freezeSecond();
        $this->it = User::factory()->withRole(SystemRole::It)->create(['email' => 'it@example.com']);
        $this->actingAs($this->it, 'clerk');
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $block = Block::factory()->create();
        $input = ['type' => 'DEVICE', 'value' => 'phone-1', 'reason' => 'x'];
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');

        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, $input)->assertForbidden();
        $this->postJson(self::URL."/{$block->id}/lift", ['reason' => 'x'])->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL, $input)->assertUnauthorized();
        $this->postJson(self::URL."/{$block->id}/lift", ['reason' => 'x'])->assertUnauthorized();
        $this->assertDatabaseCount('blocks', 1);
    }

    public function test_the_blocks_are_listed_newest_first_and_filtered(): void
    {
        $lifted = Block::factory()->lifted()->create(['created_at' => now()->subDay(), 'lifted_by' => $this->it->id]);
        $active = Block::factory()->create();

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.id', [$active->id, $lifted->id])
            ->assertJsonPath('data.0.created_by.id', $active->created_by)
            ->assertJsonPath('data.0.lifted_by', null)
            ->assertJsonPath('data.1.lifted_by.id', $this->it->id)
            ->assertJsonPath('data.1.lift_reason', 'Reviewed');
        $this->getJson(self::URL.'?active=true')->assertOk()->assertJsonPath('data.*.id', [$active->id]);
        $this->getJson(self::URL.'?active=false')->assertOk()->assertJsonPath('data.*.id', [$lifted->id]);
    }

    public function test_the_list_is_loaded_without_a_query_per_block(): void
    {
        Block::factory()->lifted()->count(5)->create(['lifted_by' => $this->it->id]);
        $this->getJson(self::URL);

        $this->expectsDatabaseQueryCount(4);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(5, 'data');
    }

    public function test_a_block_is_created_and_logged_with_a_201(): void
    {
        $id = $this->postJson(self::URL, ['type' => 'EMAIL', 'value' => 'Stranger@Example.com', 'reason' => 'محاولات متكررة'])->assertCreated()
            ->assertJsonPath('data.value', 'stranger@example.com')
            ->assertJsonPath('data.created_by.id', $this->it->id)
            ->assertJsonPath('data.lifted_at', null)
            ->json('data.id');

        $this->assertTrue(Block::isActiveFor(BlockType::Email, 'stranger@example.com'));
        $log = AuditLog::query()->sole();
        $this->assertSame([AuditAction::BlockCreate, $id, $this->it->id], [$log->action, $log->entity_id, $log->user_id]);
    }

    public function test_a_value_is_blocked_once_until_it_is_lifted(): void
    {
        $input = ['type' => 'DEVICE', 'value' => 'phone-1', 'reason' => 'جهاز مسروق'];
        $id = $this->postJson(self::URL, $input)->assertCreated()->json('data.id');

        $this->postJson(self::URL, $input)->assertUnprocessable()
            ->assertJsonPath('code', 'block_duplicate')
            ->assertJsonValidationErrors('value');

        $this->postJson(self::URL."/{$id}/lift", ['reason' => 'وُجد الجهاز'])->assertOk();
        $this->postJson(self::URL, $input)->assertCreated();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongInputs(): array
    {
        return [
            'no type' => [['type' => null], 'type'],
            'a phone' => [['type' => 'PHONE', 'value' => '+963944000000'], 'type'],
            'no value' => [['value' => ''], 'value'],
            'wrong email' => [['value' => 'stranger'], 'value'],
            'own email' => [['value' => 'IT@example.com'], 'value'],
            'long device' => [['type' => 'DEVICE', 'value' => str_repeat('x', 101)], 'value'],
            'no reason' => [['reason' => ' '], 'reason'],
            'long reason' => [['reason' => str_repeat('x', 1001)], 'reason'],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('wrongInputs')]
    public function test_a_wrong_input_receives_a_422(array $changes, string $field): void
    {
        $this->postJson(self::URL, ['type' => 'EMAIL', 'value' => 'stranger@example.com', 'reason' => 'x', ...$changes])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('blocks', 0);
    }

    public function test_a_block_is_lifted_once(): void
    {
        $block = Block::factory()->create();

        $this->postJson(self::URL."/{$block->id}/lift")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(self::URL."/{$block->id}/lift", ['reason' => 'خطأ'])->assertOk()
            ->assertJsonPath('data.lifted_at', now()->toJSON())
            ->assertJsonPath('data.lift_reason', 'خطأ')
            ->assertJsonPath('data.lifted_by.id', $this->it->id);
        $this->postJson(self::URL."/{$block->id}/lift", ['reason' => 'ثانية'])->assertConflict()->assertJsonPath('code', 'already_lifted');
        $this->postJson(self::URL.'/999999/lift', ['reason' => 'x'])->assertNotFound();

        $this->assertFalse(Block::isActiveFor(BlockType::Email, $block->value));
        $this->assertSame(AuditAction::BlockLift, AuditLog::query()->sole()->action);
    }
}
