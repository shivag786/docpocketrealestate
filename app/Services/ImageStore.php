<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Re-encodes an uploaded image to the one format this application stores.
 *
 * WHY RE-ENCODE AT ALL
 * --------------------
 * Three reasons, in order of how much they matter:
 *
 *  1. It strips metadata. A phone photo of an Aadhaar card carries EXIF, and
 *     EXIF carries GPS coordinates. Storing the customer's home location as a
 *     side effect of storing their ID is not something anybody asked for.
 *  2. It normalises the bytes. Whatever was uploaded is decoded and written
 *     out again by GD, so a file that merely claims to be an image does not
 *     survive the trip.
 *  3. It is smaller. WebP at quality 82 is roughly a third of the JPEG an
 *     operator uploads, and these are attachments on a record that is never
 *     going to be deleted.
 *
 * Written with plain GD rather than an imaging package: this does one thing,
 * GD ships with PHP, and a dependency here would be one more thing to keep
 * current on a customer's own server.
 */
class ImageStore
{
    /**
     * Decode an upload, apply its EXIF orientation, cap its size, and return
     * the re-encoded bytes.
     *
     * @throws RuntimeException when the file cannot be decoded as an image
     */
    public function encode(UploadedFile $file): string
    {
        $raw = @file_get_contents($file->getRealPath());

        if ($raw === false || $raw === '') {
            throw new RuntimeException('The uploaded file could not be read.');
        }

        $image = @imagecreatefromstring($raw);

        // Reached when the file passed the mime check but is not actually a
        // decodable image — a renamed archive, or a truncated upload.
        if ($image === false) {
            throw new RuntimeException('The uploaded file is not a readable image.');
        }

        try {
            $image = $this->applyOrientation($image, $file);
            $image = $this->limitSize($image);

            return $this->toWebp($image);
        } finally {
            // GD resources are objects on PHP 8, but freeing explicitly keeps
            // peak memory down when several uploads arrive in one request.
            if ($image instanceof \GdImage) {
                imagedestroy($image);
            }
        }
    }

    public function extension(): string
    {
        return (string) config('members.uploads.store.format', 'webp');
    }

    /**
     * Rotate a phone photo the way its camera says it should be shown.
     *
     * Without this, a scan photographed in portrait arrives sideways for every
     * member of staff who opens it — the EXIF tag that told the phone which way
     * up it goes does not survive re-encoding, so the rotation has to be baked
     * in while the tag is still there.
     */
    private function applyOrientation(\GdImage $image, UploadedFile $file): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        // Only JPEG carries the orientation tag, and exif_read_data() emits a
        // warning on anything else.
        if (! in_array(strtolower((string) $file->getClientOriginalExtension()), ['jpg', 'jpeg'], true)) {
            return $image;
        }

        $exif = @exif_read_data($file->getRealPath());
        $orientation = (int) ($exif['Orientation'] ?? 0);

        $degrees = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($degrees === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $degrees, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    /**
     * Shrink the longest edge to the configured cap, preserving the ratio.
     *
     * Never enlarges: an image already within the cap is returned untouched,
     * because upscaling a small scan makes the file bigger without making the
     * document any more readable.
     */
    private function limitSize(\GdImage $image): \GdImage
    {
        $max = (int) config('members.uploads.store.max_dimension', 2000);

        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($max <= 0 || $longest <= $max) {
            return $image;
        }

        $ratio = $max / $longest;
        $targetW = max(1, (int) round($width * $ratio));
        $targetH = max(1, (int) round($height * $ratio));

        $resized = imagescale($image, $targetW, $targetH);

        if ($resized === false) {
            return $image;
        }

        imagedestroy($image);

        return $resized;
    }

    private function toWebp(\GdImage $image): string
    {
        // WebP has no palette mode, and a transparent PNG flattened without
        // this loses its alpha to black.
        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        ob_start();
        $ok = imagewebp($image, null, (int) config('members.uploads.store.quality', 82));
        $encoded = (string) ob_get_clean();

        if (! $ok || $encoded === '') {
            throw new RuntimeException('The image could not be converted.');
        }

        return $encoded;
    }
}
