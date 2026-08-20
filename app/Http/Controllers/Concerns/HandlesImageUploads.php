<?php

namespace App\Http\Controllers\Concerns;

use App\Contracts\HasImage;
use App\Services\ImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Shared handling for the optional photo attached to a record.
 *
 * Three screens now accept an image on the same terms — upload, replace,
 * remove, and clean up on delete — so the rules live here rather than being
 * repeated per module.
 */
trait HandlesImageUploads
{
    /**
     * Validation rules for an optional photo.
     *
     * @return array<string, array<int, string>>
     */
    protected function imageRules(): array
    {
        return [
            'image' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:4096'],
            'remove_image' => ['boolean'],
        ];
    }

    /**
     * Columns to merge into the record for this request.
     *
     * Returns an empty array when the photo is untouched, so an ordinary edit
     * never disturbs an image that is already there.
     *
     * @return array<string, string|null>
     */
    protected function imageColumns(
        Request $request,
        ImageService $images,
        string $directory,
        ?HasImage $existing = null,
    ): array {
        if ($request->hasFile('image')) {
            if ($existing !== null) {
                $images->delete($existing->getImagePath(), $existing->getThumbnailPath());
            }

            return $images->store($request->file('image'), $directory);
        }

        if ($existing !== null && $request->boolean('remove_image')) {
            $images->delete($existing->getImagePath(), $existing->getThumbnailPath());

            return ['image_path' => null, 'thumbnail_path' => null];
        }

        return [];
    }

    /**
     * Public URL for a stored path, or null when there is no photo.
     */
    protected function imageUrl(?string $path): ?string
    {
        return $path !== null && $path !== ''
            ? Storage::disk('public')->url($path)
            : null;
    }
}
