<?php

namespace App\Http\Controllers\Modules;

use App\Http\Controllers\Concerns\HandlesImageUploads;
use App\Http\Controllers\Concerns\RendersTables;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\ImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class CatalogueController extends Controller
{
    use HandlesImageUploads, RendersTables;

    // ------------------------------------------------------------- products

    public function products(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();
        $tracking = $request->string('tracking')->trim()->value();

        // A reporting query rather than model hydration: the on-hand total is an
        // aggregate that does not belong to the Product model.
        $rows = DB::table('products')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->leftJoin('product_stocks', 'product_stocks.product_id', '=', 'products.id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('products.name', 'like', "%{$search}%")
                    ->orWhere('products.sku', 'like', "%{$search}%")
                    ->orWhere('products.barcode', 'like', "%{$search}%");
            }))
            ->when($tracking, fn ($q) => $q->where('products.tracking_type', $tracking))
            ->groupBy(
                'products.id', 'products.sku', 'products.barcode',
                'products.image_path', 'products.thumbnail_path', 'products.name',
                'products.tracking_type', 'products.cost_price', 'products.selling_price',
                'products.reorder_level', 'products.is_active',
                'products.category_id', 'products.brand_id', 'products.unit_id',
                'categories.name', 'brands.name', 'units.short_name',
            )
            ->orderBy('products.name')
            ->select(
                'products.id',
                'products.sku',
                'products.barcode',
                'products.image_path',
                'products.thumbnail_path',
                'products.name',
                'products.tracking_type',
                'products.cost_price',
                'products.selling_price',
                'products.reorder_level',
                'products.is_active',
                'products.category_id',
                'products.brand_id',
                'products.unit_id',
                'categories.name as category',
                'brands.name as brand',
                'units.short_name as unit',
                DB::raw('COALESCE(SUM(product_stocks.quantity), 0) as on_hand'),
            )
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'barcode' => $p->barcode,
                'image' => $this->imageUrl($p->thumbnail_path),
                'name' => $p->name,
                'category' => $p->category ?? '—',
                'brand' => $p->brand ?? '—',
                'tracking_type' => $p->tracking_type,
                'cost_price' => $this->money((float) $p->cost_price),
                'selling_price' => $this->money((float) $p->selling_price),
                'on_hand' => $this->qty((float) $p->on_hand).' '.($p->unit ?? ''),
                '_tone' => (float) $p->on_hand <= (float) $p->reorder_level ? 'warning' : null,
                // Raw values the edit dialog needs, not shown as columns.
                '_form' => [
                    'sku' => $p->sku,
                    'barcode' => $p->barcode,
                    'name' => $p->name,
                    'category_id' => $p->category_id,
                    'brand_id' => $p->brand_id,
                    'unit_id' => $p->unit_id,
                    'tracking_type' => $p->tracking_type,
                    'cost_price' => (float) $p->cost_price,
                    'selling_price' => (float) $p->selling_price,
                    'reorder_level' => (float) $p->reorder_level,
                    'is_active' => (bool) $p->is_active,
                    '_image' => $this->imageUrl($p->thumbnail_path),
                ],
            ]);

        $stockValue = (float) DB::table('product_stocks')
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->sum(DB::raw('product_stocks.quantity * products.cost_price'));

        return $this->table(
            title: 'Products',
            description: 'Everything you buy and sell, with what is currently on hand.',
            columns: [
                $this->column('image', '', 'image'),
                $this->column('sku', 'SKU'),
                $this->column('name', 'Product'),
                $this->column('category', 'Category'),
                $this->column('brand', 'Brand'),
                $this->column('tracking_type', 'Tracking', 'badge'),
                $this->column('cost_price', 'Cost', 'money', 'right'),
                $this->column('selling_price', 'Price', 'money', 'right'),
                $this->column('on_hand', 'On hand', 'text', 'right'),
            ],
            rows: $rows,
            summary: [
                $this->tile('Products', (string) Product::count()),
                $this->tile('Active', (string) Product::where('is_active', true)->count()),
                $this->tile('Batch tracked', (string) Product::where('tracking_type', 'batch')->count()),
                $this->tile('Stock value', $this->money($stockValue)),
            ],
            filters: ['search' => $search, 'tracking' => $tracking],
            searchPlaceholder: 'Search name, SKU or barcode',
            fields: [
                $this->field('image', 'Photo', 'image', width: 'full',
                    help: 'JPEG, PNG, WebP or GIF up to 4 MB. Resized automatically.'),
                $this->field('name', 'Product name', 'text', required: true, width: 'full'),
                $this->field('sku', 'SKU', 'text', required: true, width: 'half', placeholder: 'e.g. SKU-0041'),
                $this->field('barcode', 'Barcode', 'text', width: 'half'),
                $this->field('category_id', 'Category', 'select', options: $this->options(Category::orderBy('name')->get()), width: 'half'),
                $this->field('brand_id', 'Brand', 'select', options: $this->options(Brand::orderBy('name')->get()), width: 'half'),
                $this->field('unit_id', 'Unit', 'select', options: $this->options(Unit::orderBy('name')->get()), width: 'half'),
                $this->field('tracking_type', 'Tracking', 'select', required: true,
                    options: $this->enumOptions(['none', 'batch', 'serial']),
                    help: 'Batch adds expiry tracking; serial tracks each unit individually.', width: 'half'),
                $this->field('cost_price', 'Cost price', 'money', width: 'half',
                    help: 'Recalculated automatically as stock is received.'),
                $this->field('selling_price', 'Selling price', 'money', required: true, width: 'half'),
                $this->field('reorder_level', 'Reorder level', 'number', width: 'half',
                    help: 'Products at or below this show as low stock.'),
                $this->field('is_active', 'Active', 'checkbox', width: 'full'),
            ],
            routes: [
                'store' => route('products.store', absolute: false),
                'update' => route('products.update', ['product' => '__ID__'], absolute: false),
                'destroy' => route('products.destroy', ['product' => '__ID__'], absolute: false),
            ],
            managePermission: 'products.create',
            recordLabel: 'product',
        );
    }

    public function storeProduct(Request $request, ImageService $images): RedirectResponse
    {
        $data = $this->validateProduct($request)
            + $this->imageColumns($request, $images, 'products');

        $product = Product::create($data);

        $this->toast("{$product->name} was added.");

        return back();
    }

    public function updateProduct(Request $request, Product $product, ImageService $images): RedirectResponse
    {
        $data = $this->validateProduct($request, $product)
            + $this->imageColumns($request, $images, 'products', $product);

        $product->update($data);

        $this->toast("{$product->name} was updated.");

        return back();
    }

    public function destroyProduct(Product $product, ImageService $images): RedirectResponse
    {
        if ($product->movements()->exists()) {
            throw ValidationException::withMessages([
                'record' => 'This product already has stock movements. Deactivate it instead of deleting it.',
            ]);
        }

        $name = $product->name;
        $images->delete($product->image_path, $product->thumbnail_path);
        $product->delete();

        $this->toast("{$name} was removed.");

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProduct(Request $request, ?Product $product = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:64', Rule::unique('products', 'sku')->ignore($product?->id)],
            'barcode' => ['nullable', 'string', 'max:64'],
            'category_id' => ['nullable', Rule::exists('categories', 'id')],
            'brand_id' => ['nullable', Rule::exists('brands', 'id')],
            'unit_id' => ['nullable', Rule::exists('units', 'id')],
            'tracking_type' => ['required', Rule::in(['none', 'batch', 'serial'])],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
            ...$this->imageRules(),
        ]);

        // The upload itself is handled separately; only column values go on
        // to the model.
        return Arr::except($validated, ['image', 'remove_image']);
    }

    // ----------------------------------------------------------- categories

    public function categories(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        $rows = Category::query()
            ->withCount('products')
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Category $c) => [
                'id' => $c->id,
                'image' => $this->imageUrl($c->thumbnail_path),
                'name' => $c->name,
                'slug' => $c->slug,
                'products_count' => (string) $c->products_count,
                '_form' => [
                    'name' => $c->name,
                    '_image' => $this->imageUrl($c->thumbnail_path),
                ],
            ]);

        return $this->table(
            title: 'Categories',
            description: 'Groupings used to organise the product catalogue.',
            columns: [
                $this->column('image', '', 'image'),
                $this->column('name', 'Category'),
                $this->column('slug', 'Slug'),
                $this->column('products_count', 'Products', 'number', 'right'),
            ],
            rows: $rows,
            summary: [$this->tile('Categories', (string) Category::count())],
            filters: ['search' => $search],
            searchPlaceholder: 'Search categories',
            fields: [
                $this->field('name', 'Category name', 'text', required: true),
                $this->field('image', 'Photo', 'image',
                    help: 'Optional. Shown beside the category wherever it is listed.'),
            ],
            routes: [
                'store' => route('categories.store', absolute: false),
                'update' => route('categories.update', ['category' => '__ID__'], absolute: false),
                'destroy' => route('categories.destroy', ['category' => '__ID__'], absolute: false),
            ],
            managePermission: 'categories.manage',
            recordLabel: 'category',
        );
    }

    public function storeCategory(Request $request, ImageService $images): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:categories,name'],
            ...$this->imageRules(),
        ]);

        Category::create(
            Arr::except($data, ['image', 'remove_image'])
            + ['slug' => Str::slug($data['name'])]
            + $this->imageColumns($request, $images, 'categories')
        );

        $this->toast("{$data['name']} was added.");

        return back();
    }

    public function updateCategory(Request $request, Category $category, ImageService $images): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->ignore($category->id)],
            ...$this->imageRules(),
        ]);

        $category->update(
            Arr::except($data, ['image', 'remove_image'])
            + ['slug' => Str::slug($data['name'])]
            + $this->imageColumns($request, $images, 'categories', $category)
        );

        $this->toast("{$category->name} was updated.");

        return back();
    }

    public function destroyCategory(Category $category, ImageService $images): RedirectResponse
    {
        $this->guardInUse($category->products()->count(), 'category', 'products');

        $name = $category->name;
        $images->delete($category->image_path, $category->thumbnail_path);
        $category->delete();

        $this->toast("{$name} was removed.");

        return back();
    }

    // --------------------------------------------------------------- brands

    public function brands(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        $rows = Brand::query()
            ->withCount('products')
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Brand $b) => [
                'id' => $b->id,
                'image' => $this->imageUrl($b->thumbnail_path),
                'name' => $b->name,
                'slug' => $b->slug,
                'products_count' => (string) $b->products_count,
                '_form' => [
                    'name' => $b->name,
                    '_image' => $this->imageUrl($b->thumbnail_path),
                ],
            ]);

        return $this->table(
            title: 'Brands',
            description: 'Manufacturers and labels attached to your products.',
            columns: [
                $this->column('image', '', 'image'),
                $this->column('name', 'Brand'),
                $this->column('slug', 'Slug'),
                $this->column('products_count', 'Products', 'number', 'right'),
            ],
            rows: $rows,
            summary: [$this->tile('Brands', (string) Brand::count())],
            filters: ['search' => $search],
            searchPlaceholder: 'Search brands',
            fields: [
                $this->field('name', 'Brand name', 'text', required: true),
                $this->field('image', 'Logo', 'image',
                    help: 'Optional. Shown beside the brand wherever it is listed.'),
            ],
            routes: [
                'store' => route('brands.store', absolute: false),
                'update' => route('brands.update', ['brand' => '__ID__'], absolute: false),
                'destroy' => route('brands.destroy', ['brand' => '__ID__'], absolute: false),
            ],
            managePermission: 'brands.manage',
            recordLabel: 'brand',
        );
    }

    public function storeBrand(Request $request, ImageService $images): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:brands,name'],
            ...$this->imageRules(),
        ]);

        Brand::create(
            Arr::except($data, ['image', 'remove_image'])
            + ['slug' => Str::slug($data['name'])]
            + $this->imageColumns($request, $images, 'brands')
        );

        $this->toast("{$data['name']} was added.");

        return back();
    }

    public function updateBrand(Request $request, Brand $brand, ImageService $images): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('brands', 'name')->ignore($brand->id)],
            ...$this->imageRules(),
        ]);

        $brand->update(
            Arr::except($data, ['image', 'remove_image'])
            + ['slug' => Str::slug($data['name'])]
            + $this->imageColumns($request, $images, 'brands', $brand)
        );

        $this->toast("{$brand->name} was updated.");

        return back();
    }

    public function destroyBrand(Brand $brand, ImageService $images): RedirectResponse
    {
        $this->guardInUse($brand->products()->count(), 'brand', 'products');

        $name = $brand->name;
        $images->delete($brand->image_path, $brand->thumbnail_path);
        $brand->delete();

        $this->toast("{$name} was removed.");

        return back();
    }

    // ---------------------------------------------------------------- units

    public function units(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        $rows = Unit::query()
            ->withCount('products')
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Unit $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'short_name' => $u->short_name,
                'products_count' => (string) $u->products_count,
                '_form' => ['name' => $u->name, 'short_name' => $u->short_name],
            ]);

        return $this->table(
            title: 'Units of measure',
            description: 'How quantities are counted for each product.',
            columns: [
                $this->column('name', 'Unit'),
                $this->column('short_name', 'Short'),
                $this->column('products_count', 'Products', 'number', 'right'),
            ],
            rows: $rows,
            summary: [$this->tile('Units', (string) Unit::count())],
            filters: ['search' => $search],
            searchPlaceholder: 'Search units',
            fields: [
                $this->field('name', 'Unit name', 'text', required: true, width: 'half', placeholder: 'Kilogram'),
                $this->field('short_name', 'Short form', 'text', required: true, width: 'half', placeholder: 'kg'),
            ],
            routes: [
                'store' => route('units.store', absolute: false),
                'update' => route('units.update', ['unit' => '__ID__'], absolute: false),
                'destroy' => route('units.destroy', ['unit' => '__ID__'], absolute: false),
            ],
            managePermission: 'units.manage',
            recordLabel: 'unit',
        );
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:units,name'],
            'short_name' => ['required', 'string', 'max:16'],
        ]);

        Unit::create($data);

        $this->toast("{$data['name']} was added.");

        return back();
    }

    public function updateUnit(Request $request, Unit $unit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('units', 'name')->ignore($unit->id)],
            'short_name' => ['required', 'string', 'max:16'],
        ]);

        $unit->update($data);

        $this->toast("{$unit->name} was updated.");

        return back();
    }

    public function destroyUnit(Unit $unit): RedirectResponse
    {
        $this->guardInUse($unit->products()->count(), 'unit', 'products');

        $name = $unit->name;
        $unit->delete();

        $this->toast("{$name} was removed.");

        return back();
    }

    private function guardInUse(int $count, string $what, string $dependents): void
    {
        if ($count > 0) {
            throw ValidationException::withMessages([
                'record' => "This {$what} is still used by {$count} {$dependents}. Reassign them first.",
            ]);
        }
    }
}
