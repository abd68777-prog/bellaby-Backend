<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\Agent;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class SaveAgent
{
    /**
     * @param  array<string, mixed>  $data  Validated.
     */
    public function create(array $data): Agent
    {
        return DB::transaction(function () use ($data): Agent {
            $except = ($data['is_active'] ?? true) ? ['governorate_ids', 'deactivation_reason'] : ['governorate_ids'];
            $agent = Agent::query()->create(Arr::except($data, $except));
            $agent->governorates()->sync($data['governorate_ids'] ?? []);
            $agent->recordAudit(AuditAction::AgentCreate, after: $agent->auditSnapshot());

            return $agent;
        });
    }

    /**
     * @param  array<string, mixed>  $data  Validated; only what changes.
     */
    public function update(Agent $agent, array $data): Agent
    {
        return DB::transaction(function () use ($agent, $data): Agent {
            $agent = Agent::query()->lockForUpdate()->findOrFail($agent->id);
            $columns = Arr::except($data, 'governorate_ids');

            // A reason sent with `is_active = false` replaces the stored one,
            // and an agent that is back has none.
            if ($data['is_active'] ?? $agent->is_active) {
                unset($columns['deactivation_reason']);

                if (! $agent->is_active) {
                    $columns['deactivation_reason'] = null;
                }
            } elseif (! isset($data['is_active'], $data['deactivation_reason'])) {
                unset($columns['deactivation_reason']);
            }
            $governorates = array_key_exists('governorate_ids', $data) ? $this->ordered($data['governorate_ids']) : null;
            $moves = $governorates !== null && $governorates !== $agent->governorates->modelKeys();

            if ($moves || (clone $agent)->fill($columns)->isDirty()) {
                $agent->audited(AuditAction::AgentUpdate, function () use ($agent, $columns, $governorates): void {
                    $agent->update($columns);

                    if ($governorates !== null) {
                        $agent->governorates()->sync($governorates);
                    }
                });
            }

            // The app's sync shows an agent's governorates, and looks at this time.
            if ($moves) {
                Agent::query()->whereKey($agent->id)->update(['updated_at' => now()]);
            }

            return $agent;
        });
    }

    /**
     * As the relation lists them, to tell whether they changed.
     *
     * @param  array<int, int|string>  $ids
     * @return list<int>
     */
    private function ordered(array $ids): array
    {
        $ids = array_map(intval(...), array_values($ids));
        sort($ids);

        return $ids;
    }
}
