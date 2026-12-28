<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The contract's `Settings`, in part. The read-only fields are ignored.
 */
class UpdateSettingsRequest extends FormRequest
{
    /**
     * @var array<string, array{int, int}> The contract's `minimum` and `maximum`.
     */
    private const array LIMITS = [
        'workday_hours' => [1, 12],
        'max_payment_term_days' => [1, 120],
        'payment_alert_days_before' => [0, 30],
        'expiry_alert_days' => [1, 365],
        'visit_range_m' => [50, 2000],
        'duplicate_visit_window_days' => [1, 60],
        'visit_auto_close_hours' => [1, 12],
        'clock_skew_minutes' => [1, 60],
        'transfer_unconfirmed_alert_hours' => [1, 240],
        'flag_handling_work_hours' => [8, 240],
        'contract_alert_days' => [1, 365],
        'low_rep_sample_balance' => [0, 1000],
        // The contract sets no limits for these.
        'report_deadline_work_days.MONTHLY' => [1, 60],
        'report_deadline_work_days.QUARTERLY' => [1, 60],
        'report_deadline_work_days.ANNUAL' => [1, 60],
    ];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = ['report_deadline_work_days' => ['sometimes', 'required', 'array']];

        foreach (self::LIMITS as $field => [$minimum, $maximum]) {
            $rules[$field] = ['sometimes', 'required', 'integer:strict', 'min:'.$minimum, 'max:'.$maximum];
        }

        return $rules;
    }
}
