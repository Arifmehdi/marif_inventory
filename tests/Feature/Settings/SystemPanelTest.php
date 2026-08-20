<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Support\Permissions;
use App\Support\SystemDiagnostics;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The System panel exists so a server without terminal access can still be
 * diagnosed and repaired, which makes its permissions worth pinning down.
 */
class SystemPanelTest extends TestCase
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

    public function test_an_admin_sees_the_diagnostics(): void
    {
        $this->actingAs($this->userWithRole(Permissions::ADMIN))
            ->get(route('settings.system'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/system')
                ->has('storage')
                ->has('environment')
                ->has('tabs')
                ->has('linkExists')
            );
    }

    public function test_the_system_tab_is_listed_alongside_the_settings_groups(): void
    {
        $this->actingAs($this->userWithRole(Permissions::ADMIN))
            ->get(route('settings.application', ['group' => 'company']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tabs.5.key', 'system')
                ->where('tabs.5.label', 'System')
            );
    }

    public function test_a_seller_cannot_see_the_panel(): void
    {
        $this->actingAs($this->userWithRole(Permissions::SALES))
            ->get(route('settings.system'))
            ->assertForbidden();
    }

    public function test_a_viewer_can_read_diagnostics_but_not_run_the_actions(): void
    {
        // Manager holds settings.view but not settings.manage.
        $manager = $this->userWithRole(Permissions::MANAGER);

        $this->actingAs($manager)->get(route('settings.system'))->assertOk();

        $this->actingAs($manager)
            ->post(route('settings.system.link'))
            ->assertForbidden();

        $this->actingAs($manager)
            ->post(route('settings.system.caches'))
            ->assertForbidden();
    }

    public function test_a_seller_cannot_run_the_actions_either(): void
    {
        $sales = $this->userWithRole(Permissions::SALES);

        $this->actingAs($sales)->post(route('settings.system.link'))->assertForbidden();
        $this->actingAs($sales)->post(route('settings.system.caches'))->assertForbidden();
    }

    public function test_guests_are_sent_to_the_login_screen(): void
    {
        $this->get(route('settings.system'))->assertRedirect(route('login'));
        $this->post(route('settings.system.link'))->assertRedirect(route('login'));
    }

    public function test_an_admin_can_clear_the_caches(): void
    {
        $this->actingAs($this->userWithRole(Permissions::ADMIN))
            ->post(route('settings.system.caches'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_creating_the_link_reports_success_when_it_is_already_correct(): void
    {
        // The link already exists in this checkout, so the action should
        // recognise that rather than failing.
        $this->actingAs($this->userWithRole(Permissions::ADMIN))
            ->post(route('settings.system.link'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue(file_exists(public_path('storage')));
    }

    public function test_every_check_has_the_shape_the_screen_expects(): void
    {
        $diagnostics = app(SystemDiagnostics::class);

        foreach ([...$diagnostics->storage(), ...$diagnostics->environment()] as $check) {
            $this->assertArrayHasKey('key', $check);
            $this->assertArrayHasKey('label', $check);
            $this->assertArrayHasKey('detail', $check);
            $this->assertArrayHasKey('fix', $check);

            $this->assertContains(
                $check['status'],
                ['ok', 'warning', 'fail', 'info'],
                "Unexpected status on the {$check['key']} check.",
            );

            // A failure the operator cannot act on is not worth reporting.
            if ($check['status'] === 'fail') {
                $this->assertNotNull($check['fix'], "The {$check['key']} check fails without saying what to do.");
            }
        }
    }

    public function test_debug_mode_is_reported_as_a_problem(): void
    {
        config(['app.debug' => true]);

        $checks = collect(app(SystemDiagnostics::class)->environment())
            ->keyBy('key');

        $this->assertSame('fail', $checks['debug']['status']);
        $this->assertStringContainsString('APP_DEBUG=false', (string) $checks['debug']['fix']);
    }

    public function test_a_subdirectory_mismatch_is_detected(): void
    {
        config([
            'app.url' => 'https://example.com/inventory',
            'filesystems.disks.public.url' => '/storage',
        ]);

        $checks = collect(app(SystemDiagnostics::class)->storage())->keyBy('key');

        $this->assertArrayHasKey('subdirectory', $checks);
        $this->assertSame('fail', $checks['subdirectory']['status']);
        $this->assertStringContainsString('FILESYSTEM_PUBLIC_URL', (string) $checks['subdirectory']['fix']);
    }

    public function test_no_subdirectory_check_appears_for_a_root_install(): void
    {
        config(['app.url' => 'https://example.com']);

        $keys = array_column(app(SystemDiagnostics::class)->storage(), 'key');

        $this->assertNotContains('subdirectory', $keys);
    }
}
