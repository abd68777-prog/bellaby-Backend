<?php

namespace App\Models;

use App\Enums\ListKey;
use App\Models\Concerns\Auditable;
use Database\Factories\ListEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One value of a settings list. Records point at it by id, so renaming it
 * renames it in them too. Never deleted: deactivated.
 *
 * @property int $id
 * @property ListKey $list_key
 * @property string $name
 * @property int $position
 * @property bool $is_active
 * @property ?string $system_key
 */
#[Fillable(['list_key', 'name', 'position', 'is_active'])]
class ListEntry extends Model
{
    use Auditable;

    /** @use HasFactory<ListEntryFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'list' => $this->list_key,
            'name' => $this->name,
            'order' => $this->position,
            'is_active' => $this->is_active,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'list_key' => ListKey::class,
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
