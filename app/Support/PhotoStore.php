<?php

namespace App\Support;

use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Employee photos.
 *
 * With CLOUDINARY_URL set, photos are uploaded to Cloudinary and shown from
 * there; the employees.image column holds the Cloudinary URL. (Saving them on
 * the web server's disk doesn't work on hosts like Heroku, which wipe the disk
 * on every restart.) Without it, e.g. in local development, photos are saved in
 * public/uploads.
 *
 * Older records hold a name like "v1672240269-abc123.jpg": the Cloudinary
 * version and ID with the "/" replaced. Those are turned back into Cloudinary
 * URLs, and fall back to public/uploads when no Cloudinary account is set.
 */
class PhotoStore
{
    private const FOLDER = 'smnhs/employees';
    private const LEGACY = '/^v(\d+)-(.+)$/';

    private ?Cloudinary $cloudinary = null;

    public function __construct(private ?string $cloudinaryUrl)
    {
    }

    /** Stores the photo and returns the value to keep in employees.image. */
    public function store(UploadedFile $file): string
    {
        if ($this->cloudinaryUrl) {
            $result = $this->cloudinary()->uploadApi()->upload($file->getRealPath(), [
                'folder' => self::FOLDER,
                'resource_type' => 'image',
            ]);
            return $result['secure_url'];
        }

        $name = 'local-' . Str::random(20) . '.' . ($file->guessExtension() ?: 'jpg');
        $file->move(public_path('uploads'), $name);
        return 'uploads/' . $name;
    }

    /** Removes a stored photo. Failures are logged, not thrown, so they never block an edit or delete. */
    public function delete(?string $image): void
    {
        if (!$image) {
            return;
        }

        try {
            if (str_starts_with($image, 'uploads/local-')) {
                @unlink(public_path($image));
                return;
            }

            $publicId = $this->publicId($image);
            if ($publicId && $this->cloudinaryUrl) {
                $this->cloudinary()->uploadApi()->destroy($publicId);
            }
        } catch (\Throwable $e) {
            Log::warning('Could not delete employee photo', ['image' => $image, 'error' => $e->getMessage()]);
        }
    }

    /** URL to show for a stored photo, or null when there is none. */
    public function url(?string $image): ?string
    {
        if (!$image) {
            return null;
        }
        if (preg_match('#^https?://#', $image)) {
            return $image;
        }
        if (str_starts_with($image, 'uploads/')) {
            return asset($image);
        }
        if (preg_match(self::LEGACY, $image, $m) && ($cloud = $this->cloudName())) {
            return "https://res.cloudinary.com/{$cloud}/image/upload/v{$m[1]}/{$m[2]}";
        }
        return asset('uploads/' . $image);
    }

    /** The Cloudinary public ID for a stored value, or null if it isn't a Cloudinary photo. */
    public function publicId(string $image): ?string
    {
        if (preg_match('#/image/upload/(?:v\d+/)?(.+)\.[A-Za-z0-9]+$#', $image, $m)) {
            return $m[1];
        }
        if (preg_match(self::LEGACY, $image, $m)) {
            return pathinfo($m[2], PATHINFO_FILENAME);
        }
        return null;
    }

    private function cloudName(): ?string
    {
        return $this->cloudinaryUrl ? (parse_url($this->cloudinaryUrl, PHP_URL_HOST) ?: null) : null;
    }

    private function cloudinary(): Cloudinary
    {
        return $this->cloudinary ??= new Cloudinary($this->cloudinaryUrl);
    }
}
