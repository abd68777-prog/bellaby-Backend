<?php

namespace Tests\Feature\Models\Concerns;

use App\Enums\AuditAction;
use App\Enums\ConfidentialEntity;
use App\Models\AccessLog;
use App\Models\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AppendOnlyBuilderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  Closure(AuditLog|AccessLog): mixed  $attempt
     */
    #[DataProvider('attempts')]
    public function test_a_log_record_cannot_be_changed_or_deleted(Closure $attempt): void
    {
        $user = User::factory()->create();
        $logs = [
            AuditLog::query()->create([
                'action' => AuditAction::UserCreate,
                'entity_type' => AuditAction::UserCreate->entity(),
                'entity_id' => $user->id,
            ]),
            AccessLog::query()->create([
                'user_id' => $user->id,
                'entity_type' => ConfidentialEntity::Dispute,
                'entity_id' => 7,
                'entity_title' => 'Dispute 7',
            ]),
        ];

        foreach ($logs as $log) {
            $stored = $log->fresh()?->getAttributes();

            try {
                $attempt($log);
                $this->fail($log::class.' was changed.');
            } catch (LogicException) {
                $this->assertSame($stored, $log->fresh()?->getAttributes());
            }
        }
    }

    /**
     * @return array<string, array{Closure(AuditLog|AccessLog): mixed}>
     */
    public static function attempts(): array
    {
        return [
            'save' => [fn (AuditLog|AccessLog $log) => $log->forceFill(['entity_id' => 999])->save()],
            'delete' => [fn (AuditLog|AccessLog $log) => $log->delete()],
            'bulk update' => [fn (AuditLog|AccessLog $log) => $log->newQuery()->update(['entity_id' => 999])],
            'bulk delete' => [fn (AuditLog|AccessLog $log) => $log->newQuery()->delete()],
            'bulk force delete' => [fn (AuditLog|AccessLog $log) => $log->newQuery()->forceDelete()],
            'increment' => [fn (AuditLog|AccessLog $log) => $log->newQuery()->increment('entity_id')],
            'decrement' => [fn (AuditLog|AccessLog $log) => $log->newQuery()->decrement('entity_id')],
            'upsert' => [fn (AuditLog|AccessLog $log) => $log->newQuery()->upsert([['id' => $log->id, 'entity_id' => 999]], ['id'])],
            'update or insert' => [fn (AuditLog|AccessLog $log) => $log->newQuery()->updateOrInsert(['id' => $log->id], ['entity_id' => 999])],
            'truncate' => [fn (AuditLog|AccessLog $log) => $log->newQuery()->truncate()],
        ];
    }
}
