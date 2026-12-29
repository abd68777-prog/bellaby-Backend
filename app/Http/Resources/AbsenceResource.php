<?php

namespace App\Http\Resources;

use App\Enums\DayStatus;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of the attendance list for a work day without a session.
 */
class AbsenceResource extends JsonResource
{
    public function __construct(private readonly User $rep, private readonly string $workDate)
    {
        parent::__construct($rep);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => null,
            'row_type' => 'ABSENCE',
            'rep' => new UserRefResource($this->rep),
            'work_date' => $this->workDate,
            'day_status' => DayStatus::Absent,
        ];
    }
}
