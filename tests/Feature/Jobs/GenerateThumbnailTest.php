<?php

namespace Tests\Feature\Jobs;

use App\Jobs\GenerateThumbnail;
use App\Models\Upload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GenerateThumbnailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{int, int}|null The size of the thumbnail, or null when none was made.
     */
    private function thumbnailSize(string $contents): ?array
    {
        Storage::fake('local');
        $upload = Upload::factory()->create();
        Storage::disk('local')->put($upload->path, $contents);

        GenerateThumbnail::dispatchSync($upload);

        $path = $upload->refresh()->thumbnail_path;

        if ($path === null) {
            return null;
        }

        [$width, $height] = (array) getimagesizefromstring((string) Storage::disk('local')->get($path));

        return [$width, $height];
    }

    private function jpeg(int $width, int $height): string
    {
        return UploadedFile::fake()->image('photo.jpg', $width, $height)->getContent();
    }

    public function test_the_longest_side_becomes_400_pixels(): void
    {
        $this->assertSame([400, 200], $this->thumbnailSize($this->jpeg(1000, 500)));
    }

    public function test_a_small_picture_is_not_enlarged(): void
    {
        $this->assertSame([80, 60], $this->thumbnailSize($this->jpeg(80, 60)));
    }

    public function test_a_photo_taken_with_the_phone_turned_is_put_upright(): void
    {
        // An EXIF block that holds one field: orientation 6, a quarter turn.
        $tiff = "MM\0*".pack('N', 8).pack('n', 1).pack('nnNnn', 0x0112, 3, 1, 6, 0).pack('N', 0);
        $exif = "Exif\0\0".$tiff;
        $photo = substr_replace($this->jpeg(1000, 500), "\xFF\xE1".pack('n', strlen($exif) + 2).$exif, 2, 0);

        $this->assertSame([200, 400], $this->thumbnailSize($photo));
    }

    public function test_an_unreadable_picture_keeps_no_thumbnail(): void
    {
        $this->assertNull($this->thumbnailSize('not a picture'));
    }

    public function test_a_picture_too_large_to_open_keeps_no_thumbnail(): void
    {
        // Only the header says 30000 × 30000: opening it would exhaust the memory.
        $header = 'IHDR'.pack('NN', 30000, 30000)."\x08\x02\0\0\0";
        $png = "\x89PNG\r\n\x1a\n".pack('N', 13).$header.pack('N', crc32($header));

        $this->assertNull($this->thumbnailSize($png));
    }
}
