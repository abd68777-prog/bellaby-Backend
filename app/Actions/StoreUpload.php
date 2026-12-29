<?php

namespace App\Actions;

use App\Enums\ErrorCode;
use App\Enums\UploadPurpose;
use App\Exceptions\ApiException;
use App\Jobs\GenerateThumbnail;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

final readonly class StoreUpload
{
    public function __construct(private AttachVisitPhoto $photos) {}

    /**
     * @throws ApiException When the file breaks the limits of its purpose.
     */
    public function handle(User $user, UploadedFile $file, UploadPurpose $purpose, ?string $visitClientUuid = null): Upload
    {
        if ($file->getSize() > $purpose->maxMegabytes() * 1024 * 1024) {
            throw new ApiException(ErrorCode::FileTooLarge);
        }

        // Read from the content: the name and type the client sends prove nothing.
        $mime = (string) $file->getMimeType();

        if (! in_array($mime, $purpose->allowedMimes(), true)) {
            throw ApiException::forField(ErrorCode::FileTypeNotAllowed, 'file');
        }

        $id = (string) Str::uuid7();
        $disk = config()->string($purpose->isPublic() ? 'uploads.public_disk' : 'uploads.private_disk');
        $path = $file->storeAs($purpose->value.'/'.now()->format('Y/m'), $id.'.'.$file->extension(), $disk);

        $upload = Upload::query()->create([
            'id' => $id,
            'user_id' => $user->id,
            'purpose' => $purpose,
            'disk' => $disk,
            'path' => $path,
            'name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'mime' => $mime,
            'size_bytes' => $file->getSize(),
            'visit_client_uuid' => $visitClientUuid,
        ]);

        if ($purpose === UploadPurpose::VisitPhoto && $visitClientUuid !== null) {
            $this->photos->handle($user->id, $visitClientUuid);
        }

        if (in_array($mime, GenerateThumbnail::SUPPORTED_MIMES, true)) {
            GenerateThumbnail::dispatch($upload);
        }

        return $upload;
    }
}
