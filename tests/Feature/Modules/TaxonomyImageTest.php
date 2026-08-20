<?php

namespace Tests\Feature\Modules;

use App\Models\Brand;
use App\Models\Category;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Categories and brands take the same optional photo as products, through the
 * shared HandlesImageUploads trait.
 */
class TaxonomyImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('public');
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Permissions::ADMIN);

        return $user;
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('logo.png', 700, 700);
    }

    public function test_a_category_can_be_created_without_a_photo(): void
    {
        $this->actingAs($this->admin())
            ->post(route('categories.store'), ['name' => 'Plain Category'])
            ->assertRedirect();

        $category = Category::firstOrFail();

        $this->assertNull($category->image_path);
        $this->assertNull($category->thumbnail_path);
    }

    public function test_a_category_can_be_created_with_a_photo(): void
    {
        $this->actingAs($this->admin())->post(route('categories.store'), [
            'name' => 'Pictured Category',
            'image' => $this->photo(),
        ])->assertRedirect();

        $category = Category::firstOrFail();

        $this->assertNotNull($category->image_path);
        Storage::disk('public')->assertExists($category->image_path);
        Storage::disk('public')->assertExists($category->thumbnail_path);
        $this->assertStringStartsWith('categories/', $category->image_path);
    }

    public function test_a_brand_logo_is_stored_in_its_own_directory(): void
    {
        $this->actingAs($this->admin())->post(route('brands.store'), [
            'name' => 'Pictured Brand',
            'image' => $this->photo(),
        ])->assertRedirect();

        $brand = Brand::firstOrFail();

        $this->assertStringStartsWith('brands/', $brand->image_path);
        Storage::disk('public')->assertExists($brand->image_path);
    }

    public function test_a_photo_can_be_added_to_an_existing_category(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('categories.store'), ['name' => 'Later Photo']);
        $category = Category::firstOrFail();
        $this->assertNull($category->image_path);

        $this->actingAs($admin)->post(route('categories.update', $category), [
            '_method' => 'put',
            'name' => 'Later Photo',
            'image' => $this->photo(),
        ])->assertRedirect();

        $category->refresh();

        $this->assertNotNull($category->image_path);
        Storage::disk('public')->assertExists($category->image_path);
    }

    public function test_renaming_a_category_keeps_its_photo_and_updates_the_slug(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('categories.store'), [
            'name' => 'Original Name', 'image' => $this->photo(),
        ]);

        $category = Category::firstOrFail();
        $original = $category->image_path;

        $this->actingAs($admin)->post(route('categories.update', $category), [
            '_method' => 'put',
            'name' => 'Renamed Category',
        ])->assertRedirect();

        $category->refresh();

        $this->assertSame('Renamed Category', $category->name);
        $this->assertSame('renamed-category', $category->slug);
        $this->assertSame($original, $category->image_path);
        Storage::disk('public')->assertExists($original);
    }

    public function test_replacing_a_brand_logo_deletes_the_old_file(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('brands.store'), [
            'name' => 'Swap Logo', 'image' => $this->photo(),
        ]);

        $brand = Brand::firstOrFail();
        $old = $brand->image_path;

        $this->actingAs($admin)->post(route('brands.update', $brand), [
            '_method' => 'put',
            'name' => 'Swap Logo',
            'image' => $this->photo(),
        ])->assertRedirect();

        $brand->refresh();

        $this->assertNotSame($old, $brand->image_path);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($brand->image_path);
    }

    public function test_a_category_photo_can_be_removed(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('categories.store'), [
            'name' => 'Clear Photo', 'image' => $this->photo(),
        ]);

        $category = Category::firstOrFail();
        $old = $category->image_path;

        $this->actingAs($admin)->post(route('categories.update', $category), [
            '_method' => 'put',
            'name' => 'Clear Photo',
            'remove_image' => true,
        ])->assertRedirect();

        $category->refresh();

        $this->assertNull($category->image_path);
        Storage::disk('public')->assertMissing($old);
    }

    public function test_deleting_a_brand_removes_its_logo(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('brands.store'), [
            'name' => 'Doomed Brand', 'image' => $this->photo(),
        ]);

        $brand = Brand::firstOrFail();
        $image = $brand->image_path;
        $thumb = $brand->thumbnail_path;

        $this->actingAs($admin)
            ->delete(route('brands.destroy', $brand))
            ->assertRedirect();

        Storage::disk('public')->assertMissing($image);
        Storage::disk('public')->assertMissing($thumb);
    }

    public function test_a_non_image_upload_is_rejected_for_categories(): void
    {
        $this->actingAs($this->admin())->post(route('categories.store'), [
            'name' => 'Bad Upload',
            'image' => UploadedFile::fake()->create('sheet.xlsx', 50),
        ])->assertSessionHasErrors('image');

        $this->assertSame(0, Category::count());
    }

    public function test_the_category_screen_exposes_the_thumbnail(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('categories.store'), [
            'name' => 'Shown Category', 'image' => $this->photo(),
        ]);

        $this->actingAs($admin)
            ->get(route('categories.index'))
            ->assertInertia(fn ($page) => $page
                ->where('rows.data.0.name', 'Shown Category')
                ->whereNot('rows.data.0.image', null)
            );
    }
}
