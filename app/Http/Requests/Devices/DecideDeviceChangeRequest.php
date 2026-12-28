<?php

namespace App\Http\Requests\Devices;

use App\Enums\DeviceChangeRequestStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideDeviceChangeRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::enum(DeviceChangeRequestStatus::class)->except(DeviceChangeRequestStatus::Pending)],
            'reason' => [
                Rule::requiredIf($this->input('decision') === DeviceChangeRequestStatus::Rejected->value),
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    public function decision(): DeviceChangeRequestStatus
    {
        return DeviceChangeRequestStatus::from($this->validated('decision'));
    }
}
