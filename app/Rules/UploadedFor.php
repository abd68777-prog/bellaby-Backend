<?php

namespace App\Rules;

use App\Enums\UploadPurpose;
use App\Models\Upload;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;

/**
 * A file that the user uploaded for this purpose, or the one the record has.
 */
final readonly class UploadedFor implements ValidationRule
{
    public function __construct(
        private UploadPurpose $purpose,
        private ?string $currentUploadId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === $this->currentUploadId) {
            return;
        }

        $isUsable = Upload::query()
            ->whereKey($value)
            ->where(['purpose' => $this->purpose, 'user_id' => Auth::id()])
            ->exists();

        if (! $isUsable) {
            $fail('validation.exists')->translate();
        }
    }
}
