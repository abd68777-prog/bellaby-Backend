<?php

namespace Tests\Feature\Models;

use App\Enums\UploadPurpose;
use App\Http\Resources\AttachmentResource;
use App\Models\Upload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Storage::fake() replaces the signed links with a stub, so these tests use
     * the real disks inside a folder of their own.
     */
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/uploads-'.getmypid());
        config(['filesystems.disks.local.root' => $this->root.'/private', 'filesystems.disks.public.root' => $this->root.'/public']);
        Storage::forgetDisk(['local', 'public']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_a_private_file_opens_for_15_minutes_and_then_returns_403(): void
    {
        $upload = Upload::factory()->create();
        Storage::disk('local')->put($upload->path, 'content');
        $url = $upload->url();

        $this->travel(14)->minutes();
        $this->get($url)->assertOk()->assertStreamedContent('content');

        $this->travel(2)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_a_private_file_without_a_signature_returns_403(): void
    {
        $upload = Upload::factory()->create();
        Storage::disk('local')->put($upload->path, 'content');

        $this->get('/files/'.$upload->path)->assertForbidden();
        $this->get('/storage/'.$upload->path)->assertNotFound();
    }

    public function test_a_website_image_has_a_permanent_link(): void
    {
        $upload = Upload::factory()->create(['purpose' => UploadPurpose::ItemImage, 'disk' => 'public']);
        Storage::disk('public')->put($upload->path, 'content');
        $url = $upload->url();

        $this->travel(1)->years();

        $this->assertStringNotContainsString('signature', $url);
        $this->get($url)->assertOk()->assertStreamedContent('content');
    }

    public function test_a_private_file_on_s3_gets_a_link_signed_for_15_minutes(): void
    {
        config(['filesystems.disks.s3' => [
            ...config()->array('filesystems.disks.s3'),
            'key' => 'test', 'secret' => 'test', 'region' => 'auto', 'bucket' => 'private', 'endpoint' => 'https://s3.example.com',
        ]]);

        $url = Upload::factory()->create(['disk' => 's3'])->url();

        // The SDK counts from its own clock, so a second may have passed.
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertEqualsWithDelta(900, (int) $query['X-Amz-Expires'], 5);
        $this->assertStringContainsString('X-Amz-Signature=', $url);
    }

    public function test_the_attachment_resource_has_the_contracts_fields(): void
    {
        $upload = Upload::factory()->create();

        $attachment = (new AttachmentResource($upload))->resolve();

        $this->assertSame(['upload_id', 'url', 'name', 'mime', 'size_bytes', 'thumbnail_url'], array_keys($attachment));
        $this->assertNull($attachment['thumbnail_url']);
    }
}
