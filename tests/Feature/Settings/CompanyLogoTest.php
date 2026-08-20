<?php

namespace Tests\Feature\Settings;

use App\Facades\Setting;
use App\Models\User;
use App\Services\ImageService;
use App\Support\Permissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CompanyLogoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('public');
        Setting::flush();
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Permissions::ADMIN);

        return $user;
    }

    /**
     * A PNG with a genuinely transparent region, which is what a real logo is.
     */
    private function transparentLogo(int $width = 400, int $height = 120): UploadedFile
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);

        $clear = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $clear);

        // An opaque blob in the middle so the image is not entirely empty.
        $solid = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledellipse($canvas, (int) ($width / 2), (int) ($height / 2), 60, 60, $solid);

        $path = tempnam(sys_get_temp_dir(), 'logo').'.png';
        imagepng($canvas, $path);
        imagedestroy($canvas);

        return new UploadedFile($path, 'logo.png', 'image/png', null, true);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function companyPayload(array $extra = []): array
    {
        return [
            '_method' => 'put',
            'values' => [
                'name' => 'Karim Traders',
                'legal_name' => null,
                'email' => null,
                'phone' => null,
                'address' => null,
                'tax_number' => null,
            ],
        ] + $extra;
    }

    public function test_both_logos_can_be_uploaded_independently(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload([
                'logo_light' => $this->transparentLogo(),
                'logo_dark' => $this->transparentLogo(),
            ]),
        )->assertRedirect();

        Setting::flush();

        $light = Setting::get('company.logo_light');
        $dark = Setting::get('company.logo_dark');

        $this->assertNotNull($light);
        $this->assertNotNull($dark);
        $this->assertNotSame($light, $dark, 'The two logos must be stored separately.');

        Storage::disk('public')->assertExists($light);
        Storage::disk('public')->assertExists($dark);
    }

    public function test_only_one_logo_is_required(): void
    {
        $this->actingAs($this->admin())->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload(['logo_light' => $this->transparentLogo()]),
        )->assertRedirect()->assertSessionHasNoErrors();

        Setting::flush();

        $this->assertNotNull(Setting::get('company.logo_light'));
        $this->assertNull(Setting::get('company.logo_dark'));
    }

    public function test_a_logo_keeps_its_transparency(): void
    {
        // This is the whole reason logos do not go through the product image
        // path, which flattens onto white.
        $stored = app(ImageService::class)
            ->storeLogo($this->transparentLogo(), 'company');

        $binary = Storage::disk('public')->get($stored);
        $image = imagecreatefromstring($binary);

        $this->assertNotFalse($image);

        // A corner pixel was transparent going in and must still be.
        $colour = imagecolorat($image, 0, 0);
        $alpha = ($colour >> 24) & 0x7F;

        imagedestroy($image);

        $this->assertGreaterThan(
            100,
            $alpha,
            'The corner should still be transparent; it was flattened.',
        );
    }

    public function test_a_logo_keeps_its_aspect_ratio_and_is_capped(): void
    {
        $stored = app(ImageService::class)
            ->storeLogo($this->transparentLogo(1600, 400), 'company');

        $image = imagecreatefromstring(Storage::disk('public')->get($stored));

        // 1600x400 capped to a 512px longest edge stays 4:1, not squared off.
        $this->assertSame(512, imagesx($image));
        $this->assertSame(128, imagesy($image));

        imagedestroy($image);
    }

    public function test_replacing_a_logo_deletes_the_previous_file(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload(['logo_light' => $this->transparentLogo()]),
        );

        Setting::flush();
        $original = Setting::get('company.logo_light');

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload(['logo_light' => $this->transparentLogo()]),
        )->assertRedirect();

        Setting::flush();

        $this->assertNotSame($original, Setting::get('company.logo_light'));
        Storage::disk('public')->assertMissing($original);
    }

    public function test_a_logo_can_be_removed(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload(['logo_dark' => $this->transparentLogo()]),
        );

        Setting::flush();
        $path = Setting::get('company.logo_dark');

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload(['remove_logo_dark' => true]),
        )->assertRedirect();

        Setting::flush();

        $this->assertNull(Setting::get('company.logo_dark'));
        Storage::disk('public')->assertMissing($path);
    }

    public function test_saving_other_company_fields_leaves_the_logos_alone(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload(['logo_light' => $this->transparentLogo()]),
        );

        Setting::flush();
        $original = Setting::get('company.logo_light');

        // A plain rename must not wipe the branding.
        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload(),
        )->assertRedirect();

        Setting::flush();

        $this->assertSame($original, Setting::get('company.logo_light'));
        Storage::disk('public')->assertExists($original);
    }

    public function test_both_logos_are_shared_with_every_page(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload([
                'logo_light' => $this->transparentLogo(),
                'logo_dark' => $this->transparentLogo(),
            ]),
        );

        Setting::flush();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->whereNot('branding.logoLight', null)
                ->whereNot('branding.logoDark', null)
            );

        // Including the signed-out pages, which show the dark brand panel.
        // A signed-in visitor is redirected away from /login, so drop the
        // session first.
        auth()->logout();

        $this->get(route('login'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->whereNot('branding.logoDark', null)
            );
    }

    public function test_branding_is_null_when_no_logo_has_been_uploaded(): void
    {
        $this->actingAs($this->admin())
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('branding.logoLight', null)
                ->where('branding.logoDark', null)
            );
    }

    // ------------------------------------------------------------- favicon

    public function test_a_favicon_is_squared_without_stretching_the_source(): void
    {
        // A wide wordmark must be centred on a transparent square, not
        // squashed into one.
        $stored = app(ImageService::class)
            ->storeFavicon($this->transparentLogo(400, 120), 'company');

        $this->assertStringEndsWith('.png', $stored, 'Favicons are written as PNG.');

        $image = imagecreatefromstring(Storage::disk('public')->get($stored));

        $this->assertSame(180, imagesx($image));
        $this->assertSame(180, imagesy($image));

        // The padding above and below the artwork must be transparent.
        $topAlpha = (imagecolorat($image, 90, 2) >> 24) & 0x7F;
        $this->assertGreaterThan(100, $topAlpha, 'The padding should be transparent.');

        imagedestroy($image);
    }

    public function test_uploading_a_favicon_replaces_the_shipped_icons(): void
    {
        $admin = $this->admin();

        // Before: the static files the starter kit ships with.
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertSee('/favicon.ico', false)
            ->assertDontSee('/storage/company/', false);

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload(['favicon' => $this->transparentLogo(256, 256)]),
        )->assertRedirect();

        Setting::flush();

        $path = Setting::get('company.favicon');
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);

        // After: the uploaded icon, and the shipped ones are gone rather than
        // left for the browser to choose between.
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertSee('/storage/'.$path, false)
            ->assertDontSee('/favicon.ico', false);
    }

    public function test_the_favicon_can_be_removed_and_the_default_returns(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload(['favicon' => $this->transparentLogo(256, 256)]),
        );

        Setting::flush();
        $path = Setting::get('company.favicon');

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload(['remove_favicon' => true]),
        )->assertRedirect();

        Setting::flush();

        $this->assertNull(Setting::get('company.favicon'));
        Storage::disk('public')->assertMissing($path);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertSee('/favicon.ico', false);
    }

    public function test_the_favicon_is_independent_of_the_two_logos(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload([
                'logo_light' => $this->transparentLogo(),
                'logo_dark' => $this->transparentLogo(),
                'favicon' => $this->transparentLogo(256, 256),
            ]),
        )->assertRedirect();

        Setting::flush();

        $paths = [
            Setting::get('company.logo_light'),
            Setting::get('company.logo_dark'),
            Setting::get('company.favicon'),
        ];

        $this->assertCount(3, array_unique($paths), 'All three must be separate files.');
        $this->assertStringEndsWith('.webp', $paths[0]);
        $this->assertStringEndsWith('.png', $paths[2]);
    }

    public function test_an_oversized_logo_is_rejected(): void
    {
        $this->actingAs($this->admin())->post(
            route('settings.application.update', ['group' => 'company']),
            $this->companyPayload([
                'logo_light' => UploadedFile::fake()->create('huge.png', 4000, 'image/png'),
            ]),
        )->assertSessionHasErrors('logo_light');
    }
}
