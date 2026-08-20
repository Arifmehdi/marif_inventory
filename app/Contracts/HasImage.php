<?php

namespace App\Contracts;

/**
 * A record that can carry an optional photograph.
 *
 * Declared as methods rather than properties so the shared upload handling is
 * statically checkable: an interface cannot require a property in PHP.
 */
interface HasImage
{
    /** Relative path of the display image on the public disk. */
    public function getImagePath(): ?string;

    /** Relative path of the generated thumbnail on the public disk. */
    public function getThumbnailPath(): ?string;
}
