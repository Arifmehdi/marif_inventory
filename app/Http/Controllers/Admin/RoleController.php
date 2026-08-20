<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Roles that ship with the system and may not be renamed or deleted.
     */
    private const PROTECTED_ROLES = [
        Permissions::ADMIN,
        Permissions::MANAGER,
        Permissions::ACCOUNTANT,
        Permissions::STOREKEEPER,
        Permissions::SALES,
        Permissions::AUDITOR,
    ];

    public function index(): Response
    {
        $descriptions = Permissions::descriptions();

        $roles = Role::query()
            ->withCount(['permissions', 'users'])
            ->orderBy('id')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $descriptions[$role->name] ?? 'Custom role.',
                'permissions_count' => $role->permissions_count,
                'users_count' => $role->users_count,
                'is_protected' => in_array($role->name, self::PROTECTED_ROLES, true),
            ]);

        return Inertia::render('admin/roles/index', [
            'roles' => $roles,
            'totalPermissions' => count(Permissions::all()),
        ]);
    }

    public function edit(Role $role): Response
    {
        return Inertia::render('admin/roles/edit', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => Permissions::descriptions()[$role->name] ?? 'Custom role.',
                'is_protected' => in_array($role->name, self::PROTECTED_ROLES, true),
                'is_admin' => $role->name === Permissions::ADMIN,
            ],
            'catalog' => Permissions::catalog(),
            'assigned' => $role->permissions->pluck('name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:roles,name'],
        ]);

        Role::create(['name' => $data['name'], 'guard_name' => 'web']);

        $this->toast("Role \"{$data['name']}\" was created.");

        return back();
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->ignore($role->id)],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(Permissions::all())],
        ]);

        $isProtected = in_array($role->name, self::PROTECTED_ROLES, true);

        if ($isProtected && $data['name'] !== $role->name) {
            throw ValidationException::withMessages([
                'name' => 'Built-in roles cannot be renamed.',
            ]);
        }

        // The Admin role is the recovery path for every other permission, so it
        // is never allowed to lose access.
        if ($role->name === Permissions::ADMIN) {
            throw ValidationException::withMessages([
                'permissions' => 'The Admin role always holds every permission and cannot be edited.',
            ]);
        }

        $role->update(['name' => $data['name']]);
        $role->syncPermissions($data['permissions'] ?? []);

        $this->toast("{$role->name} permissions were saved.");

        return back();
    }

    public function destroy(Role $role): RedirectResponse
    {
        if (in_array($role->name, self::PROTECTED_ROLES, true)) {
            throw ValidationException::withMessages([
                'role' => 'Built-in roles cannot be deleted.',
            ]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => 'Move the users assigned to this role somewhere else first.',
            ]);
        }

        $name = $role->name;
        $role->delete();

        $this->toast("Role \"{$name}\" was deleted.");

        return back();
    }
}
