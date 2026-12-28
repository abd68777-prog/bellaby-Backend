<?php

namespace Tests\Feature\Services;

use App\Enums\UploadPurpose;
use App\Models\Upload;
use Aws\CommandInterface;
use Aws\Result;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/**
 * The two S3 disks set up for Cloudflare R2, without reaching it.
 */
class R2StorageTest extends TestCase
{
    private const string ENDPOINT = 'https://account.r2.cloudflarestorage.com';

    /** @var list<RequestInterface> */
    private array $sent = [];

    /** @var list<string> */
    private array $commands = [];

    protected function setUp(): void
    {
        parent::setUp();

        $handler = function (CommandInterface $command, RequestInterface $request): PromiseInterface {
            $this->sent[] = $request;

            $this->commands[] = $command->getName();

            return Create::promiseFor(new Result(['UploadId' => 'upload', 'ETag' => 'etag']));
        };

        foreach (['s3' => 'private', 's3_public' => 'public'] as $disk => $bucket) {
            config()->set("filesystems.disks.{$disk}", [
                ...config()->array("filesystems.disks.{$disk}"),
                'key' => 'key',
                'secret' => 'secret',
                'region' => 'auto',
                'endpoint' => self::ENDPOINT,
                'bucket' => $bucket,
                'url' => 'https://files.example.com',
                'handler' => $handler,
            ]);
            Storage::forgetDisk($disk);
        }
    }

    public function test_a_file_is_written_without_the_checksums_r2_does_not_take(): void
    {
        Storage::disk('s3')->put('contract/file.pdf', 'contents');

        $this->assertCount(1, $this->sent);
        $this->assertSame('private.account.r2.cloudflarestorage.com', $this->sent[0]->getUri()->getHost());

        $this->assertSame([], $this->checksumHeaders());
    }

    /**
     * The SDK sends a file over 16 MB in parts; a contract may be 20 MB.
     */
    public function test_a_large_file_is_written_in_parts_without_checksums(): void
    {
        $stream = tmpfile();
        ftruncate($stream, 17 * 1024 * 1024);

        Storage::disk('s3')->put('contract/large.pdf', $stream);

        $this->assertSame(['CreateMultipartUpload', 'UploadPart'], array_values(array_unique(array_slice($this->commands, 0, -1))));
        $this->assertSame('CompleteMultipartUpload', end($this->commands));
        $this->assertSame([], $this->checksumHeaders());
    }

    /**
     * @return list<string>
     */
    private function checksumHeaders(): array
    {
        $names = array_merge(...array_map(fn (RequestInterface $request): array => array_keys($request->getHeaders()), $this->sent));

        return array_values(array_filter($names, fn (string $name): bool => str_contains(strtolower($name), 'checksum')));
    }

    public function test_a_private_file_has_a_signed_link_on_the_endpoint_for_15_minutes(): void
    {
        $upload = Upload::factory()->make(['user_id' => 1, 'disk' => 's3', 'purpose' => UploadPurpose::Contract, 'path' => 'contract/file.pdf']);

        $url = $upload->url();

        $this->assertStringStartsWith('https://private.account.r2.cloudflarestorage.com/contract/file.pdf?', $url);
        $this->assertStringContainsString('X-Amz-Expires=900', $url);
        $this->assertStringContainsString('X-Amz-Signature=', $url);
    }

    public function test_a_site_image_has_a_permanent_link_on_the_public_address(): void
    {
        $upload = Upload::factory()->make(['user_id' => 1, 'disk' => 's3_public', 'purpose' => UploadPurpose::SiteImage, 'path' => 'site_image/a.jpg']);

        $this->assertSame('https://files.example.com/site_image/a.jpg', $upload->url());
    }
}
