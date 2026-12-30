<?php

namespace App\Models;

use App\Enums\Kpi;
use App\Enums\SystemRole;
use App\Models\Concerns\Auditable;
use Database\Factories\KpiWeightSetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What each of a role's indicators weighs, from a month until the next set.
 *
 * @property int $id
 * @property SystemRole $role_key
 * @property string $effective_month Y-m
 * @property array<string, int> $weights By the indicator's key. Read them with `orderedWeights`.
 */
#[Fillable(['role_key', 'effective_month', 'weights'])]
class KpiWeightSet extends Model
{
    use Auditable;

    /** @use HasFactory<KpiWeightSetFactory> */
    use HasFactory;

    /**
     * What a role is rated by in a month (Y-m).
     */
    public static function inForce(SystemRole $role, string $month): ?self
    {
        return self::query()
            ->where('role_key', $role)
            ->where('effective_month', '<=', $month)
            ->orderByDesc('effective_month')
            ->first();
    }

    /**
     * In the indicators' order, which the database does not keep.
     *
     * @return array<string, int>
     */
    public function orderedWeights(): array
    {
        $weights = [];

        foreach (Kpi::of($this->role_key) as $kpi) {
            $weights[$kpi->value] = $this->weights[$kpi->value] ?? 0;
        }

        return $weights;
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'role_key' => $this->role_key,
            'effective_month' => $this->effective_month,
            'weights' => $this->orderedWeights(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['role_key' => SystemRole::class, 'weights' => 'array'];
    }
}
