<?php

namespace App\Http\Requests\Investigations;

use App\Enums\InvestigationStatus;
use App\Enums\UploadPurpose;
use App\Rules\UploadedFor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteStageRequest extends FormRequest
{
    /**
     * The last stage is completed by sending the file up for the decision.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'stage' => ['required', 'integer', 'between:1,'.(InvestigationStatus::LAST_STAGE - 1)],
            'summary' => ['required', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'list', 'max:'.UploadPurpose::InvestigationAttachment->maxFilesPerRecord()],
            'attachments.*' => [
                'bail', 'uuid', 'distinct', new UploadedFor(UploadPurpose::InvestigationAttachment),
                Rule::unique('investigation_stage_attachments', 'upload_id'),
            ],
            'fields' => ['nullable', 'array'],
            'fields.parties' => ['nullable', 'prohibited_unless:stage,3', 'array', 'list', 'max:100'],
            'fields.parties.*' => ['array'],
            'fields.parties.*.name' => ['required', 'string', 'max:200'],
            'fields.parties.*.role' => ['nullable', 'string', 'max:200'],
            'fields.hearings' => ['nullable', 'prohibited_unless:stage,4', 'array', 'list', 'max:100'],
            'fields.hearings.*' => ['array'],
            'fields.hearings.*.person' => ['required', 'string', 'max:200'],
            'fields.hearings.*.at' => ['nullable', 'date_format:Y-m-d'],
            'fields.hearings.*.statement' => ['nullable', 'string', 'max:5000'],
            'fields.root_cause' => ['nullable', 'prohibited_unless:stage,5', 'string', 'max:5000'],
        ];
    }
}
