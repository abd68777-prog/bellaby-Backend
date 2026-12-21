<?php

namespace App\Jobs;

use App\Models\Upload;
use GdImage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Makes the small JPEG copy that lists show. A picture that cannot be read or
 * is too large to open keeps none.
 */
class GenerateThumbnail implements ShouldQueue
{
    use Queueable;

    public const array SUPPORTED_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    private const int LONGEST_SIDE = 400;

    /**
     * An open picture takes about 5 bytes of memory per pixel.
     */
    private const int MAX_PIXELS = 24_000_000;

    public int $tries = 3;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Upload $upload) {}

    public function handle(): void
    {
        $disk = Storage::disk($this->upload->disk);
        $contents = (string) $disk->get($this->upload->path);
        $size = @getimagesizefromstring($contents);

        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            return;
        }

        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            return;
        }

        $path = Str::beforeLast($this->upload->path, '.').'_thumb.jpg';

        $disk->put($path, $this->toJpeg($this->upright($this->shrink($image), $contents)));
        $this->upload->update(['thumbnail_path' => $path]);
    }

    private function shrink(GdImage $image): GdImage
    {
        $ratio = min(1, self::LONGEST_SIDE / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $ratio));
        $height = max(1, (int) round(imagesy($image) * $ratio));

        // JPEG has no transparency: without a background it turns black.
        $thumbnail = imagecreatetruecolor($width, $height);
        imagefill($thumbnail, 0, 0, (int) imagecolorallocate($thumbnail, 255, 255, 255));
        imagecopyresampled($thumbnail, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $thumbnail;
    }

    /**
     * Phones store a photo as the sensor saw it and note how to turn it.
     */
    private function upright(GdImage $thumbnail, string $contents): GdImage
    {
        $degrees = match ($this->orientation($contents)) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        return $degrees === 0 ? $thumbnail : (imagerotate($thumbnail, $degrees, 0) ?: $thumbnail);
    }

    private function orientation(string $contents): int
    {
        $stream = fopen('php://memory', 'r+b');

        if ($this->upload->mime !== 'image/jpeg' || $stream === false) {
            return 1;
        }

        fwrite($stream, $contents);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        return (int) ($exif['Orientation'] ?? 1);
    }

    private function toJpeg(GdImage $thumbnail): string
    {
        ob_start();
        imagejpeg($thumbnail, quality: 80);

        return (string) ob_get_clean();
    }
}
