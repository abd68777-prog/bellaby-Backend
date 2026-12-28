<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

final readonly class SaveRole
{
    private const int GENERATED_KEY_LENGTH = 35;

    public function __construct(private PermissionRegistrar $permissions) {}

    /**
     * @param  array<string, mixed>  $input  Fields of the contract's `RoleInput`.
     */
    public function create(array $input): Role
    {
        return DB::transaction(function () use ($input): Role {
            $role = Role::query()->create([
                'name' => $input['key'] ?? $this->generateKey($input['name']),
                'label' => $input['name'],
                'platform' => $input['platform'],
                'job_description' => $input['job_description'] ?? null,
                'is_system' => false,
            ]);
            $role->syncPermissions($input['permissions']);
            $role->recordAudit(AuditAction::RoleCreate, after: $role->auditSnapshot());
            $this->refreshPermissionsOnCommit();

            return $role;
        });
    }

    /**
     * @param  array<string, mixed>  $input  Fields of the contract's `RoleInput`; the ones left out stay as they are.
     *
     * @throws ApiException When the change is not allowed for this role.
     */
    public function update(Role $role, array $input): Role
    {
        return DB::transaction(function () use ($role, $input): Role {
            $role = Role::query()->lockForUpdate()->findOrFail($role->id);
            $permissions = $input['permissions'] ?? $role->permissionKeys();

            $role->fill([
                'name' => $input['key'] ?? $role->name,
                'label' => $input['name'] ?? $role->label,
                'platform' => $input['platform'] ?? $role->platform,
            ]);

            $changesPermissions = array_diff($permissions, $role->permissionKeys()) !== []
                || array_diff($role->permissionKeys(), $permissions) !== [];

            if ($role->is_system && ($role->isDirty() || $changesPermissions)) {
                throw new ApiException(ErrorCode::SystemRoleLocked);
            }

            if ($role->isDirty('platform') && $role->users()->exists()) {
                throw new ApiException(ErrorCode::RoleInUse);
            }

            // Back to the stored values, for the log to see what changes.
            $changes = [...$role->getDirty(), ...array_intersect_key($input, ['job_description' => true])];
            $role->refresh();

            $role->audited(AuditAction::RoleUpdate, function () use ($role, $changes, $permissions): void {
                $role->update($changes);
                $role->syncPermissions($permissions);
            });
            $this->refreshPermissionsOnCommit();

            return $role;
        });
    }

    /**
     * @throws ApiException When someone has the role, or the system needs it.
     */
    public function delete(Role $role): void
    {
        DB::transaction(function () use ($role): void {
            $role = Role::query()->lockForUpdate()->findOrFail($role->id);

            if ($role->is_system) {
                throw new ApiException(ErrorCode::SystemRoleLocked);
            }

            if ($role->users()->exists()) {
                throw new ApiException(ErrorCode::RoleInUse);
            }

            $role->audited(AuditAction::RoleDelete, fn () => $role->delete());
            $this->refreshPermissionsOnCommit();
        });
    }

    /**
     * The package clears its cache at once. A request that runs before the
     * commit would then cache the old permissions for a day.
     */
    private function refreshPermissionsOnCommit(): void
    {
        DB::afterCommit(fn () => $this->permissions->forgetCachedPermissions());
    }

    /**
     * A free key out of the role's name, which is Arabic as a rule.
     */
    private function generateKey(string $name): string
    {
        $key = Str::limit(Str::slug($name, '_'), self::GENERATED_KEY_LENGTH, '');

        if (preg_match('/\A[a-z][a-z0-9_]{2,}\z/', $key) !== 1) {
            $key = rtrim('role_'.$key, '_');
        }

        $free = $key;

        for ($number = 2; Role::query()->where('name', $free)->exists(); $number++) {
            $free = $key.'_'.$number;
        }

        return $free;
    }
}
