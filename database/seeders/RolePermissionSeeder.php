<?php

namespace Database\Seeders;

use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Sync the permission catalogue and the default roles.
     *
     * This is written to be re-runnable: running it again after adding a new
     * permission to the catalogue will create it and top up the Admin role,
     * without disturbing any custom roles or assignments made in the UI.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permissions::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        // The registrar caches the permission list, so it has to be flushed
        // again here or the freshly created rows are invisible to syncPermissions().
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Admin always holds every permission, including ones added later.
        Role::findOrCreate(Permissions::ADMIN, 'web')
            ->syncPermissions(Permissions::all());

        foreach (Permissions::roleMatrix() as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');

            // Only seed a role's permissions the first time it is created, so
            // that later edits made by an admin in the UI are not overwritten.
            if ($role->permissions()->count() === 0) {
                $role->syncPermissions($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
