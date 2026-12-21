<?php

namespace Tests\Feature\Actions;

use App\Actions\StoreUpload;
use App\Enums\ErrorCode;
use App\Enums\UploadPurpose;
use App\Exceptions\ApiException;
use App\Jobs\GenerateThumbnail;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class StoreUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Queue::fake();
    }

    private function store(UploadedFile $file, UploadPurpose $purpose, ?string $visitClientUuid = null): Upload
    {
        return app(StoreUpload::class)->handle(User::factory()->rep()->create(), $file, $purpose, $visitClientUuid);
    }

    private function refusal(UploadedFile $file, UploadPurpose $purpose): ?ErrorCode
    {
        try {
            $this->store($file, $purpose);
        } catch (ApiException $exception) {
            return $exception->errorCode;
        }

        return null;
    }

    public function test_a_visit_photo_is_kept_on_the_private_disk_with_its_visit(): void
    {
        $visit = fake()->uuid();

        $upload = $this->store(UploadedFile::fake()->image('محل.jpg', 50, 50), UploadPurpose::VisitPhoto, $visit);

        Storage::disk('local')->assertExists($upload->path);
        Queue::assertPushed(GenerateThumbnail::class, 1);
        $this->assertDatabaseHas('uploads', [
            'id' => $upload->id,
            'purpose' => 'visit_photo',
            'disk' => 'local',
            'name' => 'محل.jpg',
            'mime' => 'image/jpeg',
            'visit_client_uuid' => $visit,
        ]);
    }

    public function test_an_item_image_is_kept_on_the_public_disk(): void
    {
        $upload = $this->store(UploadedFile::fake()->image('item.png'), UploadPurpose::ItemImage);

        $this->assertSame('public', $upload->disk);
        Storage::disk('public')->assertExists($upload->path);
    }

    public function test_a_file_over_the_limit_is_refused_as_too_large(): void
    {
        $atLimit = UploadedFile::fake()->image('photo.jpg')->size(5 * 1024);
        $overLimit = UploadedFile::fake()->image('photo.jpg')->size(5 * 1024 + 1);

        $this->assertNull($this->refusal($atLimit, UploadPurpose::UserPhoto));
        $this->assertSame(ErrorCode::FileTooLarge, $this->refusal($overLimit, UploadPurpose::UserPhoto));
        $this->assertDatabaseCount('uploads', 1);
    }

    public function test_the_type_is_read_from_the_content_and_not_from_the_name(): void
    {
        $script = new UploadedFile($this->temporaryFile('<?php echo 1;'), 'photo.jpg', 'image/jpeg', test: true);
        $svg = new UploadedFile($this->temporaryFile('<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>'), 'photo.png', 'image/png', test: true);

        $this->assertSame(ErrorCode::FileTypeNotAllowed, $this->refusal($script, UploadPurpose::VisitPhoto));
        $this->assertSame(ErrorCode::FileTypeNotAllowed, $this->refusal($svg, UploadPurpose::DamagePhoto));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_real_documents_are_accepted_where_the_contract_allows_them(): void
    {
        $sheet = new class implements FromArray
        {
            /**
             * @return list<list<string>>
             */
            public function array(): array
            {
                return [['a', 'b']];
            }
        };
        $excel = fn (): UploadedFile => new UploadedFile($this->temporaryFile(Excel::raw($sheet, ExcelFormat::XLSX)), 'list.xlsx', test: true);
        $pdf = new UploadedFile($this->temporaryFile("%PDF-1.4\n%%EOF"), 'contract.pdf', test: true);

        $upload = $this->store($excel(), UploadPurpose::TaskAttachment);

        $this->assertStringEndsWith('.xlsx', $upload->path);
        $this->assertSame('application/pdf', $this->store($pdf, UploadPurpose::Contract)->mime);
        $this->assertSame(ErrorCode::FileTypeNotAllowed, $this->refusal($excel(), UploadPurpose::DisputeAttachment));
        Queue::assertNothingPushed();
    }

    private function temporaryFile(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $contents);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $path;
    }
}
