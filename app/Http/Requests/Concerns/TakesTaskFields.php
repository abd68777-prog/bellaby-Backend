<?php

namespace App\Http\Requests\Concerns;

use App\Enums\UploadPurpose;
use App\Rules\UploadedFor;
use Illuminate\Validation\Rule;

/**
 * The fields that several requests about a task take.
 */
trait TakesTaskFields
{
    /**
     * A moment to come, within what the database holds.
     */
    protected const array DUE_AT = ['date', 'after:now', 'before:2037-01-01'];

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['due_at.after' => __('validation.custom.due_at.past')];
    }

    /**
     * A file belongs to one task or one submission.
     *
     * @return array<string, list<mixed>>
     */
    private function attachmentRules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'list', 'max:'.UploadPurpose::TaskAttachment->maxFilesPerRecord()],
            'attachments.*' => [
                'bail', 'uuid', 'distinct', new UploadedFor(UploadPurpose::TaskAttachment),
                Rule::unique('task_attachments', 'upload_id'), Rule::unique('task_submission_attachments', 'upload_id'),
            ],
        ];
    }
}
