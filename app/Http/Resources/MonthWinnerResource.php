<?php

namespace App\Http\Resources;

use App\Models\MonthWinner;
use App\Support\Scoring\MonthNominees;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `MonthWinner`.
 *
 * @mixin MonthWinner
 *
 * @phpstan-import-type Nominations from MonthNominees
 */
class MonthWinnerResource extends JsonResource
{
    /**
     * @param  Nominations  $nominations  From `MonthNominees`.
     */
    public function __construct(MonthWinner $winner, private readonly array $nominations)
    {
        parent::__construct($winner);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $names = array_column($this->nominations['candidates'], 'name', 'subject_id');

        return [
            'kind' => $this->kind,
            'group' => $this->comparison_group_id === null ? null : ['id' => $this->comparison_group_id, 'name' => $this->comparison_group_name],
            'month' => $this->month,
            'nominees' => $this->nominations['nominees'],
            'excluded_for_deduction' => array_map(fn (array $candidate): array => [
                'subject_id' => $candidate['subject_id'],
                'name' => $candidate['name'],
                'total' => $candidate['total'],
            ], $this->nominations['excluded']),
            'approved' => $this->approved_at === null ? null : [
                'subject_id' => $this->subject_id,
                'name' => $names[$this->subject_id] ?? '',
                'reason' => $this->reason,
                'by' => $this->approver === null ? null : new UserRefResource($this->approver),
                'at' => $this->approved_at,
            ],
            'candidates' => $this->nominations['candidates'],
        ];
    }
}
