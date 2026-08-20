<?php

namespace Database\Seeders;

use App\Contracts\HasImage;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\ImageService;
use GdImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Gives the demo catalogue generated placeholder imagery.
 *
 * These are drawn here rather than shipped as binary fixtures: a coloured tile
 * carrying the record's initials and a caption. Obviously placeholders rather
 * than real photography, but they make the catalogue, the pickers and the
 * dashboards look like a populated system.
 */
class DemoImageSeeder extends Seeder
{
    private const SIZE = 900;

    /** Muted palette, picked per record so the grid does not look garish. */
    private const PALETTE = [
        [37, 99, 235],   // blue
        [13, 148, 136],  // teal
        [5, 150, 105],   // emerald
        [217, 119, 6],   // amber
        [219, 39, 119],  // pink
        [124, 58, 237],  // violet
        [220, 38, 38],   // red
        [8, 145, 178],   // cyan
    ];

    public function run(): void
    {
        $this->generateFor(Product::query(), 'products', fn (Product $p) => [$p->name, $p->sku, $p->sku]);
        $this->generateFor(Category::query(), 'categories', fn (Category $c) => [$c->name, $c->name, $c->slug]);
        $this->generateFor(Brand::query(), 'brands', fn (Brand $b) => [$b->name, $b->name, $b->slug]);
    }

    /**
     * Remove every generated placeholder, for when real photographs arrive.
     */
    public function clear(): void
    {
        foreach (['products', 'categories', 'brands'] as $directory) {
            Storage::disk('public')->deleteDirectory($directory);
        }

        foreach ([Product::class, Category::class, Brand::class] as $model) {
            $model::query()->update(['image_path' => null, 'thumbnail_path' => null]);
        }
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  callable(mixed): array{0: string, 1: string, 2: string}  $describe
     *                                                                             Returns [name for initials, caption, seed for the colour].
     */
    private function generateFor($query, string $directory, callable $describe): void
    {
        $service = app(ImageService::class);
        $font = $this->font();

        $query->orderBy('id')->chunk(20, function ($records) use ($service, $font, $directory, $describe) {
            foreach ($records as $record) {
                if (! $record instanceof HasImage || $record->getImagePath() !== null) {
                    continue;
                }

                [$name, $caption, $seed] = $describe($record);

                $tempPath = $this->draw($name, $caption, $seed, $font);

                $file = new UploadedFile($tempPath, 'placeholder.png', 'image/png', null, true);

                $record->forceFill($service->store($file, $directory))->save();

                @unlink($tempPath);
            }
        });
    }

    /**
     * First usable TrueType font, or null to fall back to GD's bitmap font.
     */
    private function font(): ?string
    {
        $candidates = [
            'C:/Windows/Fonts/segoeui.ttf',
            'C:/Windows/Fonts/arial.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/System/Library/Fonts/Helvetica.ttc',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function draw(string $name, string $caption, string $seed, ?string $font): string
    {
        $canvas = imagecreatetruecolor(self::SIZE, self::SIZE);

        [$r, $g, $b] = self::PALETTE[crc32($seed) % count(self::PALETTE)];

        // Vertical gradient from the base colour to a darker shade, which
        // reads better behind white text than a flat fill.
        for ($y = 0; $y < self::SIZE; $y++) {
            $shade = 1 - ($y / self::SIZE) * 0.35;
            $line = imagecolorallocate(
                $canvas,
                $this->channel($r * $shade),
                $this->channel($g * $shade),
                $this->channel($b * $shade),
            );

            if ($line !== false) {
                imageline($canvas, 0, $y, self::SIZE, $y, $line);
            }
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        $faint = imagecolorallocatealpha($canvas, 255, 255, 255, 85);

        if ($white === false || $faint === false) {
            return $this->save($canvas);
        }

        $this->writeCentred($canvas, $this->initials($name), $font, 260, self::SIZE / 2 + 60, $white);
        $this->writeCentred($canvas, $caption, $font, 40, self::SIZE - 90, $faint);

        return $this->save($canvas);
    }

    /**
     * Clamp a computed colour component into the 0-255 range GD requires.
     *
     * @return int<0, 255>
     */
    private function channel(float $value): int
    {
        return max(0, min(255, (int) round($value)));
    }

    private function initials(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $letters = '';

        foreach (array_slice($words, 0, 2) as $word) {
            $letters .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $letters !== '' ? $letters : '?';
    }

    private function writeCentred(
        GdImage $canvas,
        string $text,
        ?string $font,
        int $size,
        float $baseline,
        int $colour,
    ): void {
        if ($font === null) {
            // Bitmap fallback: readable, just not elegant.
            $width = imagefontwidth(5) * strlen($text);
            imagestring($canvas, 5, (int) ((self::SIZE - $width) / 2), (int) $baseline, $text, $colour);

            return;
        }

        $box = imagettfbbox($size, 0, $font, $text);

        if ($box === false) {
            return;
        }

        $width = $box[2] - $box[0];

        imagettftext(
            $canvas,
            $size,
            0,
            (int) round((self::SIZE - $width) / 2),
            (int) round($baseline),
            $colour,
            $font,
            $text,
        );
    }

    private function save(GdImage $canvas): string
    {
        $path = tempnam(sys_get_temp_dir(), 'seedimg').'.png';

        imagepng($canvas, $path);
        imagedestroy($canvas);

        return $path;
    }
}
