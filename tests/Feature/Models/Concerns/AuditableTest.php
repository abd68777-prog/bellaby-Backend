<?php

namespace Tests\Feature\Models\Concerns;

use App\Enums\AuditAction;
use App\Enums\AuditEntity;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Fixtures\AuditedAgent;
use Tests\TestCase;

class AuditableTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_change_is_logged_with_its_user_address_and_changed_fields_only(): void
    {
        $user = User::factory()->create();
        $agent = AuditedAgent::query()->create(['name' => 'Old']);
        $this->freezeSecond();
        Route::middleware(['api', 'auth:clerk'])->post('/api/v1/audit-test', fn () => [
            'result' => $agent->audited(AuditAction::AgentUpdate, fn () => $agent->update(['name' => 'New'])),
        ]);

        $this->actingAs($user)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post('/api/v1/audit-test')
            ->assertExactJson(['result' => true]);

        $log = AuditLog::query()->sole();
        $this->assertSame($user->id, $log->user_id);
        $this->assertNull($log->on_behalf_of_id);
        $this->assertSame(AuditAction::AgentUpdate, $log->action);
        $this->assertSame(AuditEntity::Agent, $log->entity_type);
        $this->assertSame($agent->id, $log->entity_id);
        $this->assertSame(['title' => 'Old'], $log->before);
        $this->assertSame(['title' => 'New'], $log->after);
        $this->assertSame('203.0.113.7', $log->ip);
        $this->assertTrue($log->created_at->equalTo(now()));
    }

    public function test_a_failed_change_is_neither_saved_nor_logged(): void
    {
        $agent = AuditedAgent::query()->create(['name' => 'Old']);

        try {
            $agent->audited(AuditAction::AgentUpdate, function () use ($agent): never {
                $agent->update(['name' => 'New']);

                throw new RuntimeException('Stopped halfway');
            });
        } catch (RuntimeException) {
        }

        $this->assertDatabaseHas('agents', ['id' => $agent->id, 'name' => 'Old']);
        $this->assertDatabaseEmpty('audit_logs');
    }

    public function test_a_new_record_is_logged_with_all_its_fields(): void
    {
        $agent = AuditedAgent::query()->create(['name' => 'New']);

        $log = $agent->recordAudit(AuditAction::AgentCreate, after: $agent->auditSnapshot())->refresh();

        $this->assertNull($log->before);
        $this->assertEqualsCanonicalizing(['id', 'title', 'opened_at'], array_keys($log->after ?? []));
    }

    public function test_a_deleted_record_is_logged_with_what_it_held(): void
    {
        $agent = AuditedAgent::query()->create(['name' => 'Old']);
        $id = $agent->id;

        $agent->audited(AuditAction::AgentUpdate, fn () => $agent->delete());

        $log = AuditLog::query()->sole();
        $this->assertSame($id, $log->entity_id);
        $this->assertSame('Old', $log->before['title'] ?? null);
        $this->assertNull($log->after);
    }

    public function test_an_action_of_the_system_has_no_user_and_no_address(): void
    {
        $agent = AuditedAgent::query()->create(['name' => 'Old']);

        $agent->audited(AuditAction::AgentUpdate, fn () => $agent->update(['name' => 'New']));

        $this->assertDatabaseHas('audit_logs', ['entity_id' => $agent->id, 'user_id' => null, 'ip' => null]);
    }

    public function test_a_delegate_is_logged_with_whoever_they_act_for(): void
    {
        $executive = User::factory()->create();
        $delegate = User::factory()->create();
        $agent = AuditedAgent::query()->create(['name' => 'Old']);

        $this->actingAs($delegate);
        $agent->audited(AuditAction::AgentUpdate, fn () => $agent->update(['name' => 'New']), onBehalfOf: $executive);

        $this->assertDatabaseHas('audit_logs', ['user_id' => $delegate->id, 'on_behalf_of_id' => $executive->id]);
    }
}
