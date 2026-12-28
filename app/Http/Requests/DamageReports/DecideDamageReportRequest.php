<?php

namespace App\Http\Requests\DamageReports;

use App\Enums\LocationType;
use App\Enums\Responsibility;
use App\Enums\ReturnStatus;
use App\Models\DamageReport;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Damaged needs who is responsible, rejected needs why. An agent is only
 * responsible for damage in an agent's store.
 */
class DecideDamageReportRequest extends FormRequest
{
    private ?DamageReport $report = null;

    public function damageReport(): DamageReport
    {
        /** @var User $user */
        $user = $this->user();

        return $this->report ??= DamageReport::query()->visibleTo($user)->with('location')->findOrFail((int) $this->route('id'));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $allowed = $this->damageReport()->location->type === LocationType::Agent
            ? Responsibility::cases()
            : array_values(array_filter(Responsibility::cases(), fn (Responsibility $case): bool => $case !== Responsibility::Agent));

        return [
            'decision' => ['required', Rule::in([ReturnStatus::Damaged->value, ReturnStatus::Rejected->value])],
            'responsibility' => ['required_if:decision,'.ReturnStatus::Damaged->value, 'nullable', Rule::enum(Responsibility::class)->only($allowed)],
            'reason' => ['required_if:decision,'.ReturnStatus::Rejected->value, 'nullable', 'string', 'max:1000'],
        ];
    }
}
