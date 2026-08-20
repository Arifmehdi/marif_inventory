<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation;
use App\Support\Permissions;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    /**
     * @return list<string>
     */
    private function allRoles(): array
    {
        return [
            Permissions::ADMIN,
            Permissions::MANAGER,
            Permissions::ACCOUNTANT,
            Permissions::STOREKEEPER,
            Permissions::SALES,
            Permissions::AUDITOR,
        ];
    }

    public function test_every_menu_link_opens_for_the_role_that_is_offered_it(): void
    {
        foreach ($this->allRoles() as $role) {
            $user = $this->userWithRole($role);

            foreach (Navigation::for($user) as $group) {
                foreach ($group['items'] as $item) {
                    $this->actingAs($user)
                        ->get($item['href'])
                        ->assertOk(
                            "{$role} was offered {$item['title']} ({$item['href']}) but could not open it."
                        );
                }
            }
        }
    }

    public function test_the_menu_is_filtered_to_what_each_role_may_reach(): void
    {
        $titlesFor = function (string $role): array {
            $titles = [];
            foreach (Navigation::for($this->userWithRole($role)) as $group) {
                foreach ($group['items'] as $item) {
                    $titles[] = $item['title'];
                }
            }

            return $titles;
        };

        $admin = $titlesFor(Permissions::ADMIN);
        $sales = $titlesFor(Permissions::SALES);
        $keeper = $titlesFor(Permissions::STOREKEEPER);

        // Admin sees the whole menu.
        $this->assertContains('Users', $admin);
        $this->assertContains('Chart of accounts', $admin);
        $this->assertContains('Stock levels', $admin);

        // Sales sees selling, not the books or the admin screens.
        $this->assertContains('Sales', $sales);
        $this->assertContains('Customers', $sales);
        $this->assertNotContains('Users', $sales);
        $this->assertNotContains('Chart of accounts', $sales);
        $this->assertNotContains('Journal entries', $sales);

        // Storekeeper sees stock, not the money.
        $this->assertContains('Stock levels', $keeper);
        $this->assertContains('Batches & expiry', $keeper);
        $this->assertNotContains('Payments', $keeper);
        $this->assertNotContains('Chart of accounts', $keeper);

        $this->assertGreaterThan(count($sales), count($admin));
    }

    public function test_module_routes_reject_roles_without_the_permission(): void
    {
        $sales = $this->userWithRole(Permissions::SALES);

        foreach (['accounting.accounts', 'accounting.journals', 'accounting.trialBalance', 'expenses.index'] as $route) {
            $this->actingAs($sales)
                ->get(route($route))
                ->assertForbidden("Sales should not reach {$route}.");
        }
    }

    public function test_navigation_is_shared_with_the_front_end(): void
    {
        $this->actingAs($this->userWithRole(Permissions::STOREKEEPER))
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('navigation')
                ->where('navigation.0.label', 'Overview')
                ->where('navigation.0.items.0.title', 'Dashboard')
            );
    }

    public function test_guests_get_no_navigation(): void
    {
        $this->get(route('login'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('navigation', []));
    }

    public function test_the_trial_balance_screen_reports_a_balanced_ledger(): void
    {
        $this->actingAs($this->userWithRole(Permissions::ACCOUNTANT))
            ->get(route('accounting.trialBalance'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('modules/trial-balance')
                ->where('totals.balanced', true)
                ->has('result.net')
            );
    }
}
