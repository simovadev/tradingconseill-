<?php

namespace App\Services\Trading;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;

class ImageProcessor
{
    public const MAX_DIMENSION = 1920;
    public const QUALITY = 85;

    private ImageManager $manager;

    public function __construct()
    {
        $this->manager = new ImageManager(new GdDriver);
    }

    /**
     * @return array{
     *   original_path: string,
     *   processed_path: string,
     *   width: int,
     *   height: int,
     *   size_bytes: int
     * }
     */
    public function processForTrade(UploadedFile $upload, int $tradeId, string $role): array
    {
        $disk = Storage::disk('trading');
        $tradeDir = "trades/{$tradeId}";

        $disk->makeDirectory("{$tradeDir}/original");
        $disk->makeDirectory("{$tradeDir}/processed");

        $extension = strtolower($upload->getClientOriginalExtension() ?: 'png');
        $hash = Str::random(8);
        $baseName = "{$role}_{$hash}";

        $originalPath = "{$tradeDir}/original/{$baseName}.{$extension}";
        $processedPath = "{$tradeDir}/processed/{$baseName}.png";

        $disk->putFileAs("{$tradeDir}/original", $upload, "{$baseName}.{$extension}");

        $image = $this->manager->decodePath($disk->path($originalPath));

        if ($image->width() > self::MAX_DIMENSION || $image->height() > self::MAX_DIMENSION) {
            $image->scaleDown(
                width: self::MAX_DIMENSION,
                height: self::MAX_DIMENSION,
            );
        }

        $encoded = (string) $image->encode(new PngEncoder);
        $disk->put($processedPath, $encoded);

        return [
            'original_path' => $originalPath,
            'processed_path' => $processedPath,
            'width' => $image->width(),
            'height' => $image->height(),
            'size_bytes' => \strlen($encoded),
        ];
    }

    public function readAsBase64(string $path): ?string
    {
        $disk = Storage::disk('trading');

        if (! $disk->exists($path)) {
            return null;
        }

        $mime = mime_content_type($disk->path($path)) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
    }
}
