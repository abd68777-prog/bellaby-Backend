<?php

namespace App\Models;

use App\Enums\UploadPurpose;
use Database\Factories\UploadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A stored file.
 *
 * @property string $id
 * @property int $user_id
 * @property UploadPurpose $purpose
 * @property string $disk
 * @property string $path
 * @property ?string $thumbnail_path
 * @property string $name
 * @property string $mime
 * @property int $size_bytes
 * @property ?string $visit_client_uuid
 */
#[Fillable(['id', 'user_id', 'purpose', 'disk', 'path', 'thumbnail_path', 'name', 'mime', 'size_bytes', 'visit_client_uuid'])]
class Upload extends Model
{
    /** @use HasFactory<UploadFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function url(): string
    {
        return $this->linkTo($this->path);
    }

    public function thumbnailUrl(): ?string
    {
        return $this->thumbnail_path === null ? null : $this->linkTo($this->thumbnail_path);
    }

    private function linkTo(string $path): string
    {
        $disk = Storage::disk($this->disk);

        return $this->purpose->isPublic()
            ? $disk->url($path)
            : $disk->temporaryUrl($path, now()->addMinutes(config()->integer('uploads.signed_url_minutes')));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => UploadPurpose::class,
            'size_bytes' => 'integer',
        ];
    }
}
