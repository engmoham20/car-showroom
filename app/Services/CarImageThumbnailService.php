<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CarImageThumbnailService
{
    private const MAX_DIMENSION = 640;

    public function url(string $path): string
    {
        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            return $disk->url($path);
        }

        $thumbnailPath = $this->thumbnailPath($path);

        if (! $disk->exists($thumbnailPath)) {
            $this->create($path, $thumbnailPath);
        }

        return $disk->url($thumbnailPath);
    }

    public function thumbnailPath(string $path): string
    {
        return 'car-thumbnails/'.hash('sha256', $path).'.webp';
    }

    private function create(string $sourcePath, string $thumbnailPath): void
    {
        $disk = Storage::disk('public');
        $stream = $disk->readStream($sourcePath);

        if (! is_resource($stream)) {
            throw new RuntimeException("Unable to read car image [{$sourcePath}].");
        }

        try {
            $contents = stream_get_contents($stream);
        } finally {
            fclose($stream);
        }

        if ($contents === false) {
            throw new RuntimeException("Unable to read car image [{$sourcePath}].");
        }

        $source = imagecreatefromstring($contents);

        if ($source === false) {
            throw new RuntimeException("Unable to decode car image [{$sourcePath}].");
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1, self::MAX_DIMENSION / max($sourceWidth, $sourceHeight));
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));
        $thumbnail = imagecreatetruecolor($width, $height);

        if ($thumbnail === false) {
            imagedestroy($source);

            throw new RuntimeException("Unable to create thumbnail for car image [{$sourcePath}].");
        }

        try {
            imagealphablending($thumbnail, false);
            imagesavealpha($thumbnail, true);
            imagefill($thumbnail, 0, 0, imagecolorallocatealpha($thumbnail, 0, 0, 0, 127));

            if (! imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight)) {
                throw new RuntimeException("Unable to resize car image [{$sourcePath}].");
            }

            ob_start();
            $encodedSuccessfully = imagewebp($thumbnail, null, 82);
            $thumbnailContents = ob_get_clean();

            if (! $encodedSuccessfully || $thumbnailContents === false) {
                throw new RuntimeException("Unable to encode car image thumbnail [{$sourcePath}].");
            }

            if (! $disk->put($thumbnailPath, $thumbnailContents)) {
                throw new RuntimeException("Unable to store car image thumbnail [{$thumbnailPath}].");
            }
        } finally {
            imagedestroy($thumbnail);
            imagedestroy($source);
        }
    }
}
