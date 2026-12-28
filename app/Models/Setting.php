<?php

namespace App\Models;

use App\Enums\SettingGroup;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One group of the company's settings. Read them with `valuesOf`.
 *
 * @property int $id
 * @property SettingGroup $group
 * @property array<string, mixed> $values
 */
#[Fillable(['group', 'values'])]
class Setting extends Model
{
    use Auditable;

    /**
     * The group's settings in force.
     *
     * @return array<string, mixed>
     */
    public static function valuesOf(SettingGroup $group): array
    {
        $setting = self::query()->where('group', $group)->first() ?? new self(['group' => $group, 'values' => []]);

        return $setting->effectiveValues();
    }

    /**
     * @return array<string, mixed>
     */
    public function effectiveValues(): array
    {
        // In the defaults' order, so that two snapshots compare.
        return array_replace_recursive($this->group->defaults(), $this->values);
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->effectiveValues();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'group' => SettingGroup::class,
            'values' => 'array',
        ];
    }
}
