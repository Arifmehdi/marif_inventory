<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stores uploaded product photographs.
 *
 * Every upload is re-encoded rather than saved as-is: it strips whatever the
 * camera or phone attached, caps the dimensions so a 12-megapixel photo does
 * not become a 6 MB asset, and writes a small thumbnail so list screens never
 * download the full image.
 */
class ImageService
{
    /** Longest edge of the stored display image, in pixels. */
    private const MAX_EDGE = 1200;

    /** Longest edge of a stored logo, in pixels. */
    private const LOGO_EDGE = 512;

    /**
     * Favicon side length. 180px covers the largest consumer — the iOS
     * home-screen icon — and browsers scale it down for the tab.
     */
    private const FAVICON_EDGE = 180;

    /** Longest edge of the thumbnail, in pixels. */
    private const THUMB_EDGE = 320;

    private const QUALITY = 82;

    /**
     * @return array{image_path: string, thumbnail_path: string}
     */
    public function store(UploadedFile $file, string $directory): array
    {
        $source = $this->read($file);

        try {
            $name = Str::ulid()->toBase32();

            $imagePath = "{$directory}/{$name}.webp";
            $thumbPath = "{$directory}/{$name}_thumb.webp";

            $this->writeResized($source, self::MAX_EDGE, $imagePath);
            $this->writeResized($source, self::THUMB_EDGE, $thumbPath);

            return ['image_path' => $imagePath, 'thumbnail_path' => $thumbPath];
        } finally {
            imagedestroy($source);
        }
    }

    /**
     * Store a logo, keeping its transparency.
     *
     * Deliberately not store(): that flattens onto white, which is right for a
     * product photograph and ruinous for a logo meant to sit on a dark
     * background. Logos also keep their aspect ratio and are not thumbnailed.
     */
    public function storeLogo(UploadedFile $file, string $directory): string
    {
        $source = $this->read($file);

        try {
            $path = $directory.'/'.Str::ulid()->toBase32().'.webp';

            $width = imagesx($source);
            $height = imagesy($source);
            $longest = max($width, $height);
            $scale = $longest > self::LOGO_EDGE ? self::LOGO_EDGE / $longest : 1.0;

            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

            // Keep the alpha channel rather than compositing it away.
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);

            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
            }

            imagecopyresampled(
                $canvas, $source,
                0, 0, 0, 0,
                $targetWidth, $targetHeight,
                $width, $height,
            );

            ob_start();
            imagewebp($canvas, null, self::QUALITY);
            $binary = (string) ob_get_clean();

            imagedestroy($canvas);

            Storage::disk('public')->put($path, $binary);

            return $path;
        } finally {
            imagedestroy($source);
        }
    }

    /**
     * Store a favicon: a square PNG with transparency preserved.
     *
     * PNG rather than WebP because favicons are consumed by more than just
     * the page — bookmark bars, home-screen shortcuts and RSS readers among
     * them — and PNG is the format all of them handle.
     *
     * A non-square source is centred on a transparent square rather than
     * stretched, so a wide wordmark keeps its proportions.
     */
    public function storeFavicon(UploadedFile $file, string $directory): string
    {
        $source = $this->read($file);

        try {
            $path = $directory.'/'.Str::ulid()->toBase32().'.png';

            $width = imagesx($source);
            $height = imagesy($source);
            $longest = max($width, $height);

            $scale = self::FAVICON_EDGE / $longest;
            $drawWidth = max(1, (int) round($width * $scale));
            $drawHeight = max(1, (int) round($height * $scale));

            $canvas = imagecreatetruecolor(self::FAVICON_EDGE, self::FAVICON_EDGE);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);

            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($canvas, 0, 0, self::FAVICON_EDGE, self::FAVICON_EDGE, $transparent);
            }

            imagealphablending($canvas, true);

            imagecopyresampled(
                $canvas, $source,
                (int) round((self::FAVICON_EDGE - $drawWidth) / 2),
                (int) round((self::FAVICON_EDGE - $drawHeight) / 2),
                0, 0,
                $drawWidth, $drawHeight,
                $width, $height,
            );

            ob_start();
            imagepng($canvas);
            $binary = (string) ob_get_clean();

            imagedestroy($canvas);

            Storage::disk('public')->put($path, $binary);

            return $path;
        } finally {
            imagedestroy($source);
        }
    }

    /**
     * Remove a previously stored image and its thumbnail.
     */
    public function delete(?string ...$paths): void
    {
        foreach ($paths as $path) {
            if ($path !== null && $path !== '') {
                Storage::disk('public')->delete($path);
            }
        }
    }

    private function read(UploadedFile $file): GdImage
    {
        $contents = file_get_contents($file->getRealPath());

        if ($contents === false) {
            throw new RuntimeException('The uploaded image could not be read.');
        }

        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw new RuntimeException('That file is not a readable image.');
        }

        // Phones commonly record orientation in EXIF rather than rotating the
        // pixels, which is why portrait photos otherwise arrive sideways.
        return $this->applyExifOrientation($image, $file);
    }

    private function applyExifOrientation(GdImage $image, UploadedFile $file): GdImage
    {
        if (! function_exists('exif_read_data') || $file->getMimeType() !== 'image/jpeg') {
            return $image;
        }

        $exif = @exif_read_data($file->getRealPath());
        $orientation = $exif['Orientation'] ?? null;

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    private function writeResized(GdImage $source, int $maxEdge, string $path): void
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $longest = max($width, $height);

        // Never upscale: a small photo stays at its own size.
        $scale = $longest > $maxEdge ? $maxEdge / $longest : 1.0;

        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        // Flatten onto white so transparent PNGs do not turn black in WebP.
        $white = imagecolorallocate($canvas, 255, 255, 255);

        if ($white !== false) {
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);
        }

        imagecopyresampled(
            $canvas, $source,
            0, 0, 0, 0,
            $targetWidth, $targetHeight,
            $width, $height,
        );

        ob_start();
        imagewebp($canvas, null, self::QUALITY);
        $binary = (string) ob_get_clean();

        imagedestroy($canvas);

        Storage::disk('public')->put($path, $binary);
    }
}
