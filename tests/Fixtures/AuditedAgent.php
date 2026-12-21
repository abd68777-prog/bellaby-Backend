<?php

namespace Tests\Fixtures;

use App\Enums\ConfidentialEntity;
use App\Models\Agent;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\Confidential;

/**
 * Stands in for the audited and confidential models of later tasks.
 */
class AuditedAgent extends Agent implements Confidential
{
    use Auditable;

    protected $table = 'agents';

    public function auditSnapshot(): array
    {
        return ['id' => $this->id, 'title' => $this->name, 'opened_at' => $this->created_at];
    }

    public function confidentialEntity(): ConfidentialEntity
    {
        return ConfidentialEntity::Investigation;
    }

    public function confidentialTitle(): string
    {
        return $this->name;
    }
}
