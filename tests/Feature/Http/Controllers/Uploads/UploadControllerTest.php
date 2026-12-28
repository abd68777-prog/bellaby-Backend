<?php

namespace Tests\Feature\Http\Controllers\Uploads;

use App\Enums\UploadPurpose;
use App\Jobs\GenerateThumbnail;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class UploadControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/uploads';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Queue::fake();
    }

    public function test_a_guest_receives_a_401(): void
    {
        $this->postJson(self::URL)->assertUnauthorized();
    }

    public function test_a_web_user_uploads_a_file_and_receives_its_signed_link_with_a_201(): void
    {
        $user = $this->signIn(User::factory()->create(), 'clerk');

        $response = $this->upload(UploadedFile::fake()->image('damage.jpg', 40, 40), UploadPurpose::DamagePhoto)
            ->assertCreated()
            ->assertJsonPath('data.mime', 'image/jpeg');

        $upload = Upload::query()->sole();
        $response->assertJsonPath('data.upload_id', $upload->id)->assertJsonPath('data.size_bytes', $upload->size_bytes);
        $this->assertStringContainsString('expiration=', $response->json('data.url'));
        $this->assertSame($user->id, $upload->user_id);
        Storage::disk('local')->assertExists($upload->path);
        Queue::assertPushed(GenerateThumbnail::class);
    }

    public function test_a_representative_uploads_a_visit_photo_with_its_visit(): void
    {
        $this->signIn(User::factory()->rep()->create(), 'rep');
        $visit = fake()->uuid();

        $this->upload(UploadedFile::fake()->image('visit.jpg'), UploadPurpose::VisitPhoto, ['visit_client_uuid' => $visit])
            ->assertCreated();

        $this->assertDatabaseHas('uploads', ['purpose' => 'visit_photo', 'visit_client_uuid' => $visit]);
    }

    public function test_a_visit_is_kept_for_visit_photos_only(): void
    {
        $this->signIn(User::factory()->create(), 'clerk');

        $this->upload(UploadedFile::fake()->image('me.jpg'), UploadPurpose::UserPhoto, ['visit_client_uuid' => fake()->uuid()])
            ->assertCreated();

        $this->assertNull(Upload::query()->sole()->visit_client_uuid);
    }

    public function test_missing_or_unknown_fields_are_refused(): void
    {
        $this->signIn(User::factory()->create(), 'clerk');

        $this->withoutContractCheck()->postJson(self::URL)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file', 'purpose']);
        $this->withoutContractCheck()->post(self::URL, ['file' => UploadedFile::fake()->image('a.jpg'), 'purpose' => 'avatar'], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors(['purpose']);
        $this->withoutContractCheck()->upload(UploadedFile::fake()->image('a.jpg'), UploadPurpose::VisitPhoto)
            ->assertJsonValidationErrors(['visit_client_uuid']);
        $this->assertDatabaseCount('uploads', 0);
    }

    public function test_a_type_the_purpose_does_not_allow_is_a_422(): void
    {
        $this->signIn(User::factory()->create(), 'clerk');

        $this->upload(UploadedFile::fake()->image('me.webp'), UploadPurpose::UserPhoto)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'file_type_not_allowed');
        $this->assertDatabaseCount('uploads', 0);
    }

    public function test_a_file_over_the_limit_of_its_purpose_is_a_413(): void
    {
        $this->signIn(User::factory()->create(), 'clerk');

        $this->upload(UploadedFile::fake()->image('me.jpg')->size(5 * 1024 + 1), UploadPurpose::UserPhoto)
            ->assertStatus(413)
            ->assertJsonPath('code', 'file_too_large');
        $this->assertDatabaseCount('uploads', 0);
    }

    public function test_a_file_that_php_dropped_for_its_size_is_a_413(): void
    {
        $this->signIn(User::factory()->create(), 'clerk');
        $dropped = new UploadedFile(__FILE__, 'huge.pdf', error: UPLOAD_ERR_INI_SIZE, test: true);

        $this->withoutContractCheck()->upload($dropped, UploadPurpose::Contract)
            ->assertStatus(413)
            ->assertJsonPath('code', 'file_too_large');
    }

    private function signIn(User $user, string $guard): User
    {
        $this->actingAs($user, $guard);

        return $user;
    }

    /**
     * @param  array<string, string>  $extra
     * @return TestResponse<Response>
     */
    private function upload(UploadedFile $file, UploadPurpose $purpose, array $extra = []): TestResponse
    {
        return $this->post(self::URL, ['file' => $file, 'purpose' => $purpose->value, ...$extra], ['Accept' => 'application/json']);
    }
}
