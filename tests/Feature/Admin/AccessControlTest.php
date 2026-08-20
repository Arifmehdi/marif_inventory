<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_admin_can_reach_the_user_and_role_screens(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.roles.index'))->assertOk();
    }

    public function test_sales_role_is_blocked_from_the_admin_screens(): void
    {
        $sales = $this->userWithRole(Permissions::SALES);

        $this->actingAs($sales)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($sales)->get(route('admin.roles.index'))->assertForbidden();
    }

    public function test_auditor_can_view_users_but_not_create_them(): void
    {
        $auditor = $this->userWithRole(Permissions::AUDITOR);

        $this->actingAs($auditor)->get(route('admin.users.index'))->assertOk();

        $this->actingAs($auditor)->post(route('admin.users.store'), [
            'name' => 'Nope',
            'email' => 'nope@example.test',
            'password' => 'password123',
            'role' => Permissions::SALES,
        ])->assertForbidden();
    }

    public function test_guests_are_redirected_away_from_admin_screens(): void
    {
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
    }

    public function test_admin_can_create_a_user_with_a_role(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'New Storekeeper',
            'email' => 'store@example.test',
            'password' => 'password123',
            'role' => Permissions::STOREKEEPER,
            'is_active' => true,
        ])->assertRedirect();

        $created = User::where('email', 'store@example.test')->firstOrFail();

        $this->assertTrue($created->hasRole(Permissions::STOREKEEPER));
        $this->assertTrue($created->is_active);
    }

    public function test_the_last_active_admin_cannot_be_demoted(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);
        $other = $this->userWithRole(Permissions::SALES);

        $this->actingAs($other)->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => Permissions::SALES,
            'is_active' => true,
        ])->assertForbidden(); // Sales cannot manage users at all

        // Now try as a second admin being removed while one remains.
        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => Permissions::SALES,
            'is_active' => true,
        ])->assertSessionHasErrors('role');

        $this->assertTrue($admin->fresh()->hasRole(Permissions::ADMIN));
    }

    public function test_an_admin_cannot_delete_their_own_account(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_the_admin_role_permissions_cannot_be_edited(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);
        $adminRole = Role::findByName(Permissions::ADMIN);

        $this->actingAs($admin)->put(route('admin.roles.update', $adminRole), [
            'name' => Permissions::ADMIN,
            'permissions' => ['sales.view'],
        ])->assertSessionHasErrors('permissions');

        $this->assertSame(
            count(Permissions::all()),
            $adminRole->fresh()->permissions()->count(),
        );
    }

    public function test_built_in_roles_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);
        $salesRole = Role::findByName(Permissions::SALES);

        $this->actingAs($admin)
            ->delete(route('admin.roles.destroy', $salesRole))
            ->assertSessionHasErrors('role');

        $this->assertDatabaseHas('roles', ['name' => Permissions::SALES]);
    }

    public function test_a_deactivated_user_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'email' => 'frozen@example.test',
            'password' => bcrypt('password123'),
            'is_active' => false,
        ]);
        $user->assignRole(Permissions::SALES);

        $this->post(route('login.store'), [
            'email' => 'frozen@example.test',
            'password' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_an_active_user_can_still_log_in(): void
    {
        $user = User::factory()->create([
            'email' => 'active@example.test',
            'password' => bcrypt('password123'),
            'is_active' => true,
        ]);
        $user->assignRole(Permissions::SALES);

        $this->post(route('login.store'), [
            'email' => 'active@example.test',
            'password' => 'password123',
        ]);

        $this->assertAuthenticatedAs($user);
    }
}
