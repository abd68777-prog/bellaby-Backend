<?php

namespace App\Http\Resources;

use App\Enums\SettingGroup;
use App\Models\AttendanceSession;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `AttendanceSession`. Needs `AttendanceSession::RELATIONS` loaded.
 *
 * @mixin AttendanceSession
 */
class AttendanceSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $workdayHours = (int) Setting::valuesOf(SettingGroup::General)['workday_hours'];

        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'rep' => new UserRefResource($this->rep),
            'work_date' => $this->work_date,
            'planned_visits' => $this->planned_visits,
            'started_at' => $this->started_at->toIso8601ZuluString(),
            'start_location' => ['lat' => $this->start_lat, 'lng' => $this->start_lng, 'accuracy_m' => $this->start_accuracy_m, 'is_mock' => $this->start_is_mock],
            'ended_at' => $this->ended_at?->toIso8601ZuluString(),
            'end_location' => $this->end_lat === null ? null : ['lat' => $this->end_lat, 'lng' => $this->end_lng, 'accuracy_m' => $this->end_accuracy_m, 'is_mock' => (bool) $this->end_is_mock],
            'close_source' => $this->close_source,
            'duration_minutes' => $this->durationMinutes(),
            'is_full_day' => $this->isFullDay($workdayHours),
            'is_holiday' => $this->is_holiday,
            // Monitoring's flags have no table yet (BE-39).
            'flags' => [],
            'row_type' => 'SESSION',
            'day_status' => $this->dayStatus($workdayHours),
            'report_submitted' => $this->report !== null,
        ];
    }
}
