<?php

namespace App\Auth;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Writes the permission catalogue and the built-in staff roles to the database. Idempotent: missing permissions and
 * roles are created, permissions no longer in the catalogue are removed, and existing roles keep any permissions an
 * administrator gave them unless $resetRoles is true.
 */
final class PermissionSync
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly PermissionRegistrar $registrar,
    ) {}

    /** @return array{created: int, removed: int} */
    public function sync(bool $resetRoles = false): array
    {
        $result = $this->context->asSystem(fn () => DB::transaction(function () use ($resetRoles) {
            $guard = (string) config('auth.defaults.guard');
            $existing = Permission::query()->where('guard_name', $guard)->pluck('name')->all();
            $catalogue = Permissions::all();

            foreach (array_diff($catalogue, $existing) as $name) {
                Permission::query()->create(['name' => $name, 'guard_name' => $guard]);
            }
            $removed = Permission::query()->where('guard_name', $guard)->whereNotIn('name', $catalogue)->delete();
            $this->registrar->forgetCachedPermissions();

            foreach (Roles::permissions() as $name => $permissions) {
                $role = Role::query()->where('guard_name', $guard)->where('name', $name)->first();
                if ($role === null) {
                    $role = Role::query()->create(['name' => $name, 'guard_name' => $guard]);
                    $role->syncPermissions($permissions);
                } elseif ($resetRoles) {
                    $role->syncPermissions($permissions);
                }
            }

            return ['created' => count(array_diff($catalogue, $existing)), 'removed' => (int) $removed];
        }));

        $this->registrar->forgetCachedPermissions();

        return $result;
    }
}
