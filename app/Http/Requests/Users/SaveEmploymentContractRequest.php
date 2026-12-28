<?php

namespace App\Http\Requests\Users;

use App\Enums\UploadPurpose;
use App\Models\User;
use App\Rules\UploadedFor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The contract's `ContractInput`.
 */
class SaveEmploymentContractRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'file_upload_id' => ['nullable', 'uuid', new UploadedFor(UploadPurpose::Contract, $this->employee()->contract?->file_upload_id)],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
            'salary' => ['nullable', 'string', 'regex:/\A[0-9]{1,10}\.[0-9]{2}\z/'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $contract = $this->employee()->contract;
            $startsOn = $this->has('starts_on') ? $this->input('starts_on') : $contract?->starts_on?->format('Y-m-d');
            $endsOn = $this->has('ends_on') ? $this->input('ends_on') : $contract?->ends_on?->format('Y-m-d');

            if ($validator->errors()->isEmpty() && $startsOn !== null && $endsOn !== null && $endsOn < $startsOn) {
                $validator->errors()->add('ends_on', __('validation.after_or_equal', ['attribute' => __('validation.attributes.ends_on'), 'date' => $startsOn]));
            }
        }];
    }

    private function employee(): User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : new User;
    }
}
