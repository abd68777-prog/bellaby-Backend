<?php

namespace App\Http\Requests\Disputes;

use App\Enums\DisputeRisk;
use App\Enums\DisputeStatus;
use App\Enums\UploadPurpose;
use App\Http\Requests\Items\StorePricePeriodRequest;
use App\Rules\UploadedFor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteStageRequest extends FormRequest
{
    /**
     * The sixth stage is completed by the recommendation, and the seventh by
     * carrying out the decision.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'stage' => ['required', 'integer', 'between:1,'.DisputeStatus::SOLUTIONS_STAGE],
            'summary' => ['required', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'list', 'max:'.UploadPurpose::DisputeAttachment->maxFilesPerRecord()],
            'attachments.*' => [
                'bail', 'uuid', 'distinct', new UploadedFor(UploadPurpose::DisputeAttachment),
                Rule::unique('dispute_stage_attachments', 'upload_id'),
            ],
            'risk' => ['nullable', 'prohibited_unless:stage,'.DisputeStatus::RISK_STAGE, 'array'],
            'risk.level' => ['required_if:stage,'.DisputeStatus::RISK_STAGE, Rule::enum(DisputeRisk::class)],
            'risk.value' => ['nullable', 'string', 'regex:'.StorePricePeriodRequest::AMOUNT_PATTERN],
        ];
    }
}
