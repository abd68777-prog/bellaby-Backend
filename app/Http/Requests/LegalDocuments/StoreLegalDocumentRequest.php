<?php

namespace App\Http\Requests\LegalDocuments;

use App\Enums\LegalDocumentCategory;
use App\Enums\UploadPurpose;
use App\Rules\UploadedFor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLegalDocumentRequest extends FormRequest
{
    /**
     * Old documents are entered too, so the last day may have passed.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::enum(LegalDocumentCategory::class)],
            'parties' => ['nullable', 'array', 'list', 'max:20'],
            'parties.*' => ['required', 'string', 'max:200'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('starts_on'), 'after_or_equal:starts_on')],
            'alert_days' => ['nullable', 'integer', 'between:1,365'],
            'file_upload_id' => ['bail', 'required', 'uuid', new UploadedFor(UploadPurpose::LegalDocument), Rule::unique('legal_document_versions', 'file_upload_id')],
        ];
    }
}
