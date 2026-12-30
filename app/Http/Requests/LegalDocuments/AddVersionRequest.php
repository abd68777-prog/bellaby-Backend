<?php

namespace App\Http\Requests\LegalDocuments;

use App\Enums\LegalDocumentVersionKind;
use App\Enums\UploadPurpose;
use App\Rules\UploadedFor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddVersionRequest extends FormRequest
{
    /**
     * `SaveLegalDocument` compares the dates with those the document has.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $amendment = LegalDocumentVersionKind::Amendment;
        $renewal = LegalDocumentVersionKind::Renewal;
        // A new first day comes with a new last one.
        $isRenewal = $this->input('kind') === $renewal->value || (! $this->filled('kind') && $this->filled('starts_on'));

        return [
            'reason' => ['required', 'string', 'max:1000'],
            'file_upload_id' => ['bail', 'required', 'uuid', new UploadedFor(UploadPurpose::LegalDocument), Rule::unique('legal_document_versions', 'file_upload_id')],
            'kind' => ['nullable', Rule::enum(LegalDocumentVersionKind::class)->only([$amendment, $renewal])],
            'starts_on' => ['nullable', "prohibited_if:kind,{$amendment->value}", 'date_format:Y-m-d'],
            'expires_on' => ['nullable', Rule::requiredIf($isRenewal), "prohibited_if:kind,{$amendment->value}", 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['kind' => __('validation.attributes.version_kind')];
    }
}
