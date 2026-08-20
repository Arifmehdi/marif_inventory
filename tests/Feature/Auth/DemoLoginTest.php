<?php

namespace Tests\Feature\Auth;

use App\Support\DemoAccounts;
use App\Support\Permissions;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DemoLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_offers_the_demo_accounts_when_enabled(): void
    {
        config(['demo.enabled' => true]);

        $this->get(route('login'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('auth/login')
                ->where('demo.password', config('demo.password'))
                ->has('demo.accounts', 6)
                ->where('demo.accounts.0.role', Permissions::ADMIN)
            );
    }

    public function test_demo_accounts_are_hidden_when_the_flag_is_off(): void
    {
        config(['demo.enabled' => false]);

        $this->get(route('login'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('auth/login')
                ->where('demo', null)
            );
    }

    public function test_demo_accounts_are_never_exposed_in_production(): void
    {
        // Even with the flag explicitly on, production must not leak logins.
        config(['demo.enabled' => true]);
        app()->detectEnvironment(fn () => 'production');

        $this->assertFalse(DemoAccounts::enabled());

        $this->get(route('login'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('demo', null));
    }

    public function test_every_advertised_demo_account_can_actually_sign_in(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(DemoUserSeeder::class);

        foreach (DemoAccounts::all() as $account) {
            $this->post(route('login.store'), [
                'email' => $account['email'],
                'password' => DemoAccounts::password(),
            ]);

            $this->assertAuthenticated();
            $this->assertTrue(
                auth()->user()->hasRole($account['role']),
                "{$account['email']} should hold the {$account['role']} role.",
            );

            auth()->logout();
        }
    }
}
