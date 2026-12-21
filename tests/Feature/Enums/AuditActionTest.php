<?php

namespace Tests\Feature\Enums;

use App\Enums\AuditAction;
use App\Enums\AuditEntity;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class AuditActionTest extends TestCase
{
    public function test_every_action_belongs_to_a_listed_entity_and_every_entity_has_one(): void
    {
        $entities = [];

        foreach (AuditAction::cases() as $action) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+$/', $action->value);
            $entities[$action->entity()->value] = true;
        }

        $this->assertEqualsCanonicalizing(array_column(AuditEntity::cases(), 'value'), array_keys($entities));
    }

    public function test_every_decision_approval_reversal_and_cancellation_in_the_contract_has_an_action(): void
    {
        $verbs = ['decision' => 'decide', 'approve' => 'approve', 'reverse' => 'reverse', 'cancel' => 'cancel'];
        $entities = ['leaf' => 'leave', 'submission' => 'task_submission', 'revision' => 'plan_revision'];
        $checked = 0;

        foreach (Yaml::parseFile(base_path('docs/openapi.yml'))['paths'] as $path => $item) {
            $segments = array_values(array_filter(explode('/', $path), fn (string $segment): bool => $segment !== '' && ! Str::startsWith($segment, '{')));
            $verb = $verbs[array_pop($segments)] ?? null;

            if ($verb === null || ! isset($item['post'])) {
                continue;
            }

            $entity = Str::of((string) end($segments))->singular()->replace('-', '_')->toString();

            $this->assertNotNull(AuditAction::tryFrom(($entities[$entity] ?? $entity).'.'.$verb), $path);
            $checked++;
        }

        $this->assertGreaterThanOrEqual(20, $checked);
    }
}
