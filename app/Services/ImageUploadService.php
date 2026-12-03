<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageUploadService
{
    /**
     * Store an uploaded image file as WebP (with proportional resize and safe fallback).
     */
    public function storeAsWebp(
        UploadedFile $file,
        string $directory = 'products',
        string $disk = 'public',
        int $quality = 80,
        int $maxDimension = 1200
    ): string {
        $realPath = $file->getRealPath();
        $binary = $realPath ? @file_get_contents($realPath) : false;

        if ($binary !== false) {
            $webpBinary = $this->convertBinaryToWebp($binary, $quality, $maxDimension, $realPath ?: null);
            if ($webpBinary !== null) {
                $path = trim($directory, '/').'/'.Str::uuid().'.webp';
                Storage::disk($disk)->put($path, $webpBinary);

                return $path;
            }
        }

        return $file->store($directory, $disk);
    }

    /**
     * Decode a base64 data URI image and store it as WebP (with safe fallback).
     */
    public function storeBase64AsWebp(
        string $dataUri,
        string $directory = 'products',
        string $disk = 'public',
        int $quality = 80,
        int $maxDimension = 1200
    ): ?string {
        if (! preg_match('/^data:image\/([a-zA-Z0-9.+-]+);base64,/', $dataUri, $matches)) {
            return null;
        }

        $rawBase64 = substr($dataUri, strpos($dataUri, ',') + 1);
        $decoded = base64_decode($rawBase64, true);

        if ($decoded === false || $decoded === '') {
            return null;
        }

        $webpBinary = $this->convertBinaryToWebp($decoded, $quality, $maxDimension);
        if ($webpBinary !== null) {
            $path = trim($directory, '/').'/'.Str::uuid().'.webp';
            Storage::disk($disk)->put($path, $webpBinary);

            return $path;
        }

        $ext = strtolower($matches[1]);
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'jpg';

        $fallbackPath = trim($directory, '/').'/'.Str::uuid().'.'.$ext;
        Storage::disk($disk)->put($fallbackPath, $decoded);

        return $fallbackPath;
    }

    /**
     * Safely delete an old locally stored image path (ignores external URLs and data URIs).
     */
    public function deleteIfLocal(?string $path, string $disk = 'public'): void
    {
        if (! $path) {
            return;
        }

        if (
            str_starts_with($path, 'http://')
            || str_starts_with($path, 'https://')
            || str_starts_with($path, 'data:')
        ) {
            return;
        }

        if (Storage::disk($disk)->exists($path)) {
            Storage::disk($disk)->delete($path);
        }
    }

    /**
     * Convert raw image bytes to WebP binary using PHP GD.
     */
    protected function convertBinaryToWebp(
        string $binary,
        int $quality = 80,
        int $maxDimension = 1200,
        ?string $sourcePath = null
    ): ?string {
        if (! extension_loaded('gd') || ! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $image = @imagecreatefromstring($binary);
        if (! $image instanceof GdImage) {
            return null;
        }

        try {
            $image = $this->fixExifOrientation($image, $sourcePath);
            $image = $this->ensureTrueColorAlpha($image);
            $image = $this->resizeIfNeeded($image, $maxDimension);

            ob_start();
            $success = imagewebp($image, null, max(1, min(100, $quality)));
            $webpBinary = ob_get_clean();

            if (! $success || ! is_string($webpBinary) || $webpBinary === '') {
                return null;
            }

            return $webpBinary;
        } finally {
            imagedestroy($image);
        }
    }

    protected function fixExifOrientation(GdImage $image, ?string $sourcePath): GdImage
    {
        if (! $sourcePath || ! function_exists('exif_read_data') || ! function_exists('imagerotate')) {
            return $image;
        }

        $exif = @exif_read_data($sourcePath);
        $orientation = is_array($exif) ? ($exif['Orientation'] ?? null) : null;

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = @imagerotate($image, $angle, 0);
        if ($rotated instanceof GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    protected function ensureTrueColorAlpha(GdImage $image): GdImage
    {
        if (! imageistruecolor($image) && function_exists('imagepalettetotruecolor')) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, true);
        imagesavealpha($image, true);

        return $image;
    }

    protected function resizeIfNeeded(GdImage $image, int $maxDimension): GdImage
    {
        if ($maxDimension <= 0) {
            return $image;
        }

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width <= $maxDimension && $height <= $maxDimension) {
            return $image;
        }

        if ($width >= $height) {
            $newWidth = $maxDimension;
            $newHeight = max(1, (int) round(($height / $width) * $maxDimension));
        } else {
            $newHeight = $maxDimension;
            $newWidth = max(1, (int) round(($width / $height) * $maxDimension));
        }

        $resized = imagecreatetruecolor($newWidth, $newHeight);
        if (! $resized instanceof GdImage) {
            return $image;
        }

        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
        imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);

        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($image);

        return $resized;
    }
}
