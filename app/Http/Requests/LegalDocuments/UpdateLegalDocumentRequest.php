<?php

namespace App\Http\Requests\LegalDocuments;

use App\Enums\LegalDocumentCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLegalDocumentRequest extends FormRequest
{
    /**
     * The file and the dates change by a new version.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'category' => ['sometimes', 'required', Rule::enum(LegalDocumentCategory::class)],
            'parties' => ['sometimes', 'nullable', 'array', 'list', 'max:20'],
            'parties.*' => ['required', 'string', 'max:200'],
            'alert_days' => ['sometimes', 'nullable', 'integer', 'between:1,365'],
        ];
    }
}
