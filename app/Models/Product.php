<?php

namespace App\Models;

use App\Contracts\HasImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $sku
 * @property string|null $barcode
 * @property string|null $image_path
 * @property string|null $thumbnail_path
 * @property string $name
 * @property int|null $category_id
 * @property int|null $brand_id
 * @property int|null $unit_id
 * @property string $tracking_type
 * @property float|string $cost_price
 * @property float|string $selling_price
 * @property float|string $reorder_level
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Product extends Model implements HasImage
{
    /**
     * Seeded and written through explicit payloads, so mass assignment is
     * open here and every write path validates its own input.
     *
     * @var list<string>
     */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:4',
            'selling_price' => 'decimal:4',
            'reorder_level' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return HasMany<ProductStock, $this>
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
    }

    /**
     * @return HasMany<Batch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    /**
     * @return HasMany<SerialUnit, $this>
     */
    public function serialUnits(): HasMany
    {
        return $this->hasMany(SerialUnit::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function getImagePath(): ?string
    {
        return $this->image_path;
    }

    public function getThumbnailPath(): ?string
    {
        return $this->thumbnail_path;
    }
}
