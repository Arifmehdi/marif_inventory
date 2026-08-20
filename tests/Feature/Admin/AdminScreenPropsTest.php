<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminScreenPropsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Permissions::ADMIN);

        return $user;
    }

    public function test_users_screen_receives_the_props_the_page_expects(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.users.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/users/index')
                ->has('users.data', 1)
                ->has('users.data.0', fn (AssertableInertia $row) => $row
                    ->hasAll(['id', 'name', 'email', 'is_active', 'roles', 'created_at'])
                )
                ->has('roles', 6)
                ->has('filters')
            );
    }

    public function test_roles_screen_receives_the_props_the_page_expects(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.roles.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/roles/index')
                ->has('roles', 6)
                ->has('roles.0', fn (AssertableInertia $role) => $role
                    ->hasAll(['id', 'name', 'description', 'permissions_count', 'users_count', 'is_protected'])
                )
                ->where('totalPermissions', count(Permissions::all()))
            );
    }

    public function test_role_edit_screen_sends_the_full_permission_catalogue(): void
    {
        $salesRole = Role::findByName(Permissions::SALES);

        $this->actingAs($this->admin())
            ->get(route('admin.roles.edit', $salesRole))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/roles/edit')
                ->where('role.name', Permissions::SALES)
                ->where('role.is_protected', true)
                ->where('role.is_admin', false)
                ->has('catalog', count(Permissions::catalog()))
                ->has('assigned', count(Permissions::roleMatrix()[Permissions::SALES]))
            );
    }

    public function test_signed_in_user_permissions_are_shared_with_the_front_end(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Permissions::STOREKEEPER);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.roles', [Permissions::STOREKEEPER])
                ->has('auth.permissions', count(Permissions::roleMatrix()[Permissions::STOREKEEPER]))
            );
    }
}
