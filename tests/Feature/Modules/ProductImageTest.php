<?php

namespace Tests\Feature\Modules;

use App\Models\Product;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageTest extends TestCase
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

    /**
     * A real PNG rather than UploadedFile::fake()->create(), because the
     * service actually decodes and re-encodes the pixels.
     */
    private function photo(int $width = 900, int $height = 600): UploadedFile
    {
        return UploadedFile::fake()->image('photo.png', $width, $height);
    }

    public function test_creating_a_product_with_a_photo_stores_an_image_and_a_thumbnail(): void
    {
        $this->actingAs($this->admin())->post(route('products.store'), [
            'name' => 'Photographed Widget',
            'sku' => 'SKU-IMG',
            'tracking_type' => 'none',
            'selling_price' => 20,
            'image' => $this->photo(),
        ])->assertRedirect();

        $product = Product::where('sku', 'SKU-IMG')->firstOrFail();

        $this->assertNotNull($product->image_path);
        $this->assertNotNull($product->thumbnail_path);

        Storage::disk('public')->assertExists($product->image_path);
        Storage::disk('public')->assertExists($product->thumbnail_path);

        // Both are re-encoded to WebP regardless of what was uploaded.
        $this->assertStringEndsWith('.webp', $product->image_path);
        $this->assertStringEndsWith('_thumb.webp', $product->thumbnail_path);
    }

    public function test_a_large_photo_is_scaled_down_and_the_thumbnail_is_smaller_still(): void
    {
        $this->actingAs($this->admin())->post(route('products.store'), [
            'name' => 'Big Photo',
            'sku' => 'SKU-BIG',
            'tracking_type' => 'none',
            'selling_price' => 10,
            'image' => $this->photo(3000, 2000),
        ])->assertRedirect();

        $product = Product::where('sku', 'SKU-BIG')->firstOrFail();

        $full = imagecreatefromstring(Storage::disk('public')->get($product->image_path));
        $thumb = imagecreatefromstring(Storage::disk('public')->get($product->thumbnail_path));

        $this->assertNotFalse($full);
        $this->assertNotFalse($thumb);

        // 3000x2000 capped to a 1200px longest edge, thumbnail to 320px.
        $this->assertSame(1200, imagesx($full));
        $this->assertSame(800, imagesy($full));
        $this->assertSame(320, imagesx($thumb));

        imagedestroy($full);
        imagedestroy($thumb);
    }

    public function test_a_small_photo_is_never_upscaled(): void
    {
        $this->actingAs($this->admin())->post(route('products.store'), [
            'name' => 'Tiny Photo',
            'sku' => 'SKU-TINY',
            'tracking_type' => 'none',
            'selling_price' => 10,
            'image' => $this->photo(120, 90),
        ])->assertRedirect();

        $product = Product::where('sku', 'SKU-TINY')->firstOrFail();
        $full = imagecreatefromstring(Storage::disk('public')->get($product->image_path));

        $this->assertSame(120, imagesx($full));
        $this->assertSame(90, imagesy($full));

        imagedestroy($full);
    }

    public function test_replacing_a_photo_deletes_the_previous_files(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('products.store'), [
            'name' => 'Swap Me', 'sku' => 'SKU-SWAP', 'tracking_type' => 'none',
            'selling_price' => 10, 'image' => $this->photo(),
        ]);

        $product = Product::where('sku', 'SKU-SWAP')->firstOrFail();
        $oldImage = $product->image_path;
        $oldThumb = $product->thumbnail_path;

        $this->actingAs($admin)->post(route('products.update', $product), [
            '_method' => 'put',
            'name' => 'Swap Me', 'sku' => 'SKU-SWAP', 'tracking_type' => 'none',
            'selling_price' => 10, 'image' => $this->photo(),
        ])->assertRedirect();

        $product->refresh();

        $this->assertNotSame($oldImage, $product->image_path);
        Storage::disk('public')->assertMissing($oldImage);
        Storage::disk('public')->assertMissing($oldThumb);
        Storage::disk('public')->assertExists($product->image_path);
    }

    public function test_a_photo_can_be_removed_without_uploading_another(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('products.store'), [
            'name' => 'Clear Me', 'sku' => 'SKU-CLEAR', 'tracking_type' => 'none',
            'selling_price' => 10, 'image' => $this->photo(),
        ]);

        $product = Product::where('sku', 'SKU-CLEAR')->firstOrFail();
        $oldImage = $product->image_path;

        $this->actingAs($admin)->post(route('products.update', $product), [
            '_method' => 'put',
            'name' => 'Clear Me', 'sku' => 'SKU-CLEAR', 'tracking_type' => 'none',
            'selling_price' => 10, 'remove_image' => true,
        ])->assertRedirect();

        $product->refresh();

        $this->assertNull($product->image_path);
        $this->assertNull($product->thumbnail_path);
        Storage::disk('public')->assertMissing($oldImage);
    }

    public function test_editing_a_product_without_touching_the_photo_keeps_it(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('products.store'), [
            'name' => 'Keep Photo', 'sku' => 'SKU-KEEP', 'tracking_type' => 'none',
            'selling_price' => 10, 'image' => $this->photo(),
        ]);

        $product = Product::where('sku', 'SKU-KEEP')->firstOrFail();
        $original = $product->image_path;

        $this->actingAs($admin)->post(route('products.update', $product), [
            '_method' => 'put',
            'name' => 'Renamed', 'sku' => 'SKU-KEEP', 'tracking_type' => 'none',
            'selling_price' => 99,
        ])->assertRedirect();

        $product->refresh();

        $this->assertSame('Renamed', $product->name);
        $this->assertSame($original, $product->image_path);
        Storage::disk('public')->assertExists($original);
    }

    public function test_deleting_a_product_removes_its_photo(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('products.store'), [
            'name' => 'Delete Me', 'sku' => 'SKU-DEL', 'tracking_type' => 'none',
            'selling_price' => 10, 'image' => $this->photo(),
        ]);

        $product = Product::where('sku', 'SKU-DEL')->firstOrFail();
        $image = $product->image_path;
        $thumb = $product->thumbnail_path;

        $this->actingAs($admin)
            ->delete(route('products.destroy', $product))
            ->assertRedirect();

        Storage::disk('public')->assertMissing($image);
        Storage::disk('public')->assertMissing($thumb);
    }

    public function test_a_non_image_upload_is_rejected(): void
    {
        $this->actingAs($this->admin())->post(route('products.store'), [
            'name' => 'Bad Upload',
            'sku' => 'SKU-BAD',
            'tracking_type' => 'none',
            'selling_price' => 10,
            'image' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('image');

        $this->assertSame(0, Product::count());
    }

    public function test_an_oversized_upload_is_rejected(): void
    {
        $this->actingAs($this->admin())->post(route('products.store'), [
            'name' => 'Huge Upload',
            'sku' => 'SKU-HUGE',
            'tracking_type' => 'none',
            'selling_price' => 10,
            'image' => UploadedFile::fake()->create('huge.jpg', 5000, 'image/jpeg'),
        ])->assertSessionHasErrors('image');

        $this->assertSame(0, Product::count());
    }

    public function test_the_products_screen_exposes_the_thumbnail_url(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('products.store'), [
            'name' => 'Shown Widget', 'sku' => 'SKU-SHOW', 'tracking_type' => 'none',
            'selling_price' => 10, 'image' => $this->photo(),
        ]);

        $this->actingAs($admin)
            ->get(route('products.index'))
            ->assertInertia(fn ($page) => $page
                ->where('rows.data.0.sku', 'SKU-SHOW')
                ->whereNot('rows.data.0.image', null)
            );
    }
}
