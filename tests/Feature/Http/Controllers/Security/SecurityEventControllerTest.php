<?php

namespace Tests\Feature\Http\Controllers\Security;

use App\Enums\AuditAction;
use App\Enums\BlockType;
use App\Enums\SecurityEventKind;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Block;
use App\Models\SecurityEvent;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SecurityEventControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/security-events';

    private User $it;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->freezeSecond();
        $this->it = User::factory()->withRole(SystemRole::It)->create();
        $this->actingAs($this->it, 'clerk');
    }

    /**
     * @return TestResponse<Response>
     */
    private function handle(SecurityEvent $event, ?string $action = 'BLOCKED', ?string $note = 'جهاز غير معروف'): TestResponse
    {
        return $this->postJson(self::URL."/{$event->id}/handle", ['action' => $action, 'note' => $note]);
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $event = SecurityEvent::factory()->create();
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
        $this->getJson(self::URL)->assertForbidden();
        $this->handle($event)->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->handle($event)->assertUnauthorized();
        $this->assertNull($event->refresh()->handled_at);
    }

    public function test_the_events_are_listed_newest_first_and_filtered(): void
    {
        $handled = SecurityEvent::factory()->handled()->create(['kind' => SecurityEventKind::BlockedAttempt, 'occurred_at' => now()->subHour()]);
        $open = SecurityEvent::factory()->create();

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.id', [$open->id, $handled->id])
            ->assertJsonPath('data.0.email', $open->email)
            ->assertJsonPath('data.0.handled_at', null)
            ->assertJsonPath('data.1.kind', 'BLOCKED_ATTEMPT');

        foreach (['handled=true' => $handled, 'handled=false' => $open, 'kind=UNKNOWN_EMAIL' => $open, 'kind=BLOCKED_ATTEMPT&handled=true' => $handled] as $query => $event) {
            $this->getJson(self::URL.'?'.$query)->assertOk()->assertJsonPath('data.*.id', [$event->id]);
        }
    }

    public function test_a_blocked_attempt_blocks_its_phone_and_leaves_the_inbox(): void
    {
        $event = SecurityEvent::factory()->create(['kind' => SecurityEventKind::UnboundDevice, 'email' => null, 'phone' => '+963944000000', 'device_identifier' => 'phone-2']);

        $blockId = $this->handle($event)->assertOk()
            ->assertJsonPath('data.action', 'BLOCKED')
            ->assertJsonPath('data.note', 'جهاز غير معروف')
            ->assertJsonPath('data.handled_by.id', $this->it->id)
            ->assertJsonPath('data.handled_at', now()->toJSON())
            ->json('data.block_id');

        $block = Block::query()->sole();
        $this->assertSame([$blockId, BlockType::Device, 'phone-2', 'جهاز غير معروف'], [$block->id, $block->type, $block->value, $block->reason]);
        $this->assertEqualsCanonicalizing([AuditAction::BlockCreate, AuditAction::SecurityEventHandle], AuditLog::query()->pluck('action')->all());
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_the_block_stops_what_the_attempt_came_with(): void
    {
        $email = SecurityEvent::factory()->create();
        $phone = SecurityEvent::factory()->create(['email' => null, 'phone' => '+963944000000']);

        $this->handle($email)->assertOk();
        $this->handle($phone)->assertOk();

        $this->assertTrue(Block::isActiveFor(BlockType::Email, $email->email));
        $this->assertTrue(Block::isActiveFor(BlockType::Phone, '+963944000000'));
    }

    public function test_two_attempts_with_one_value_share_the_block(): void
    {
        $events = SecurityEvent::factory()->count(2)->create(['email' => 'stranger@example.com']);

        $first = $this->handle($events[0])->assertOk()->json('data.block_id');
        $this->handle($events[1])->assertOk()->assertJsonPath('data.block_id', $first);

        $this->assertDatabaseCount('blocks', 1);
    }

    public function test_an_ignored_attempt_blocks_nothing(): void
    {
        $this->handle(SecurityEvent::factory()->create(), 'IGNORED', 'موظف جديد')->assertOk()
            ->assertJsonPath('data.action', 'IGNORED')
            ->assertJsonPath('data.block_id', null);

        $this->assertDatabaseCount('blocks', 0);
    }

    public function test_a_handled_attempt_receives_a_409_with_the_first_decision(): void
    {
        $event = SecurityEvent::factory()->create();
        $this->handle($event, 'IGNORED', 'موظف جديد')->assertOk();

        $this->handle($event)->assertConflict()
            ->assertJsonPath('code', 'already_handled')
            ->assertJsonPath('current_status', 'IGNORED')
            ->assertJsonPath('decided_by.id', $this->it->id)
            ->assertJsonPath('decided_at', now()->toJSON())
            ->assertJsonPath('reason', 'موظف جديد');

        // Nobody decided on an attempt that a block refused.
        $this->withoutContractFields('current_status', 'decided_by');
        $refused = SecurityEvent::factory()->handled()->create(['kind' => SecurityEventKind::BlockedAttempt]);
        $this->handle($refused)->assertConflict()->assertJsonPath('code', 'already_handled')->assertJsonMissingPath('decided_by');

        $this->assertDatabaseCount('blocks', 0);
    }

    public function test_wrong_input_receives_a_422_and_an_unknown_event_a_404(): void
    {
        $event = SecurityEvent::factory()->create(['email' => null]);

        $this->handle($event, null)->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->handle($event, 'DELETED')->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->handle($event, 'IGNORED', ' ')->assertUnprocessable()->assertJsonValidationErrors('note');
        // It came with nothing to block.
        $this->handle($event)->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->postJson(self::URL.'/999999/handle', ['action' => 'IGNORED', 'note' => 'x'])->assertNotFound();

        $this->assertNull($event->refresh()->handled_at);
    }
}
