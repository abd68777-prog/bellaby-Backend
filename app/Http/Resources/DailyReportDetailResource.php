<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * One daily report with the visits of its day. Needs `visits.purpose` and
 * `visits.outcome` of its session loaded too.
 */
class DailyReportDetailResource extends DailyReportResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // All of them: each says where it stands.
        return [
            ...parent::toArray($request),
            'visits' => MyVisitSummaryResource::collection($this->session->visits->sortBy([['started_at', 'asc'], ['id', 'asc']])->values()),
        ];
    }
}
