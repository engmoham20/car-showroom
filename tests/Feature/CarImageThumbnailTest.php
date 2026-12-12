<?php

namespace Tests\Feature;

use App\Services\CarImageThumbnailService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CarImageThumbnailTest extends TestCase
{
    public function test_thumbnail_is_smaller_webp_and_keeps_original_image(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $source = imagecreatetruecolor(1600, 1200);
        imagefill($source, 0, 0, imagecolorallocate($source, 120, 80, 40));
        ob_start();
        imagejpeg($source, null, 90);
        $original = ob_get_clean();
        imagedestroy($source);

        $this->assertIsString($original);
        $sourcePath = 'cars/1/original.jpg';
        $disk->put($sourcePath, $original);

        $service = app(CarImageThumbnailService::class);
        $thumbnailPath = $service->thumbnailPath($sourcePath);
        $thumbnailUrl = $service->url($sourcePath);
        $dimensions = getimagesize($disk->path($thumbnailPath));

        $this->assertSame('/storage/'.$thumbnailPath, $thumbnailUrl);
        $this->assertTrue($disk->exists($thumbnailPath));
        $this->assertLessThan(strlen($original), strlen($disk->get($thumbnailPath)));
        $this->assertIsArray($dimensions);
        $this->assertSame('image/webp', $dimensions['mime']);
        $this->assertLessThanOrEqual(640, max($dimensions[0], $dimensions[1]));
        $this->assertSame($original, $disk->get($sourcePath));
    }
}
