<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()
            ->with('roles:id,name')
            ->when($request->string('search')->trim()->value(), function ($query, string $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($request->string('role')->trim()->value(), function ($query, string $role) {
                $query->role($role);
            })
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'roles' => $user->roles->pluck('name'),
                'created_at' => $user->created_at?->toDateString(),
            ]);

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'roles' => Role::orderBy('id')->pluck('name'),
            'filters' => $request->only('search', 'role'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
            'is_active' => ['boolean'],
        ]);

        $user = new User;
        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'is_active' => $data['is_active'] ?? true,
            // Staff accounts are created by an administrator, so the address is
            // treated as already confirmed rather than emailing a new employee.
            'email_verified_at' => now(),
        ])->save();

        $user->syncRoles([$data['role']]);

        $this->toast("{$user->name} was added.");

        return back();
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
            'is_active' => ['boolean'],
        ]);

        $isActive = $data['is_active'] ?? true;

        if ($user->id === $request->user()->id && ! $isActive) {
            throw ValidationException::withMessages([
                'is_active' => 'You cannot deactivate your own account.',
            ]);
        }

        $this->guardLastAdmin($user, $data['role'], $isActive);

        $user->forceFill(array_filter([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => filled($data['password'] ?? null) ? Hash::make($data['password']) : null,
        ], fn ($value) => $value !== null))->save();

        $user->forceFill(['is_active' => $isActive])->save();
        $user->syncRoles([$data['role']]);

        $this->toast("{$user->name} was updated.");

        return back();
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            throw ValidationException::withMessages([
                'user' => 'You cannot delete your own account.',
            ]);
        }

        $this->guardLastAdmin($user, newRole: null, isActive: false);

        $name = $user->name;
        $user->delete();

        $this->toast("{$name} was removed.");

        return back();
    }

    /**
     * Refuse any change that would leave the system with no active administrator.
     */
    private function guardLastAdmin(User $user, ?string $newRole, bool $isActive): void
    {
        if (! $user->hasRole(Permissions::ADMIN)) {
            return;
        }

        $staysAdmin = $newRole === Permissions::ADMIN && $isActive;

        if ($staysAdmin) {
            return;
        }

        $otherActiveAdmins = User::role(Permissions::ADMIN)
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->count();

        if ($otherActiveAdmins === 0) {
            throw ValidationException::withMessages([
                'role' => 'This is the last active administrator. Promote another user to Admin first.',
            ]);
        }
    }
}
