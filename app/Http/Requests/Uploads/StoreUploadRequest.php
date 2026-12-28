<?php

namespace App\Http\Requests\Uploads;

use App\Enums\ErrorCode;
use App\Enums\UploadPurpose;
use App\Exceptions\ApiException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * The limits of each purpose are checked by StoreUpload, which answers with the
 * contract's codes. A visit photo names its visit.
 */
class StoreUploadRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file'],
            'purpose' => ['required', Rule::enum(UploadPurpose::class)],
            'visit_client_uuid' => ['required_if:purpose,'.UploadPurpose::VisitPhoto->value, 'nullable', 'uuid'],
        ];
    }

    /**
     * PHP drops a file over its own limit before the rules see it: that is
     * still a file that is too large, not an invalid one.
     */
    protected function prepareForValidation(): void
    {
        $file = $this->file('file');

        if ($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ApiException(ErrorCode::FileTooLarge);
        }
    }
}
