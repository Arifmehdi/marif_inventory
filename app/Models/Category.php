<?php

namespace App\Models;

use App\Contracts\HasImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $image_path
 * @property string|null $thumbnail_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Category extends Model implements HasImage
{
    /**
     * Seeded and written through explicit payloads, so mass assignment is
     * open here and every write path validates its own input.
     *
     * @var list<string>
     */
    protected $guarded = [];

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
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
