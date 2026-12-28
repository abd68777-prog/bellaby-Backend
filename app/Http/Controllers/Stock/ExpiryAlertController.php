<?php

namespace App\Http\Controllers\Stock;

use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ExpiryAlertsRequest;
use App\Http\Resources\BatchRefResource;
use App\Http\Resources\ItemRefResource;
use App\Http\Resources\LocationRefResource;
use App\Models\Batch;
use App\Models\Location;
use App\Models\Setting;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Stock\Balances;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ExpiryAlertController extends Controller
{
    public function __invoke(ExpiryAlertsRequest $request, #[CurrentUser] User $viewer, BusinessCalendar $calendar): JsonResponse
    {
        $days = $request->filled('within_days') ? $request->integer('within_days') : (int) Setting::valuesOf(SettingGroup::General)['expiry_alert_days'];
        $today = CarbonImmutable::parse($calendar->today());

        $locations = Location::query()
            ->visibleTo($viewer)
            ->when($request->filled('location_id'), fn (Builder $query) => $query->whereKey($request->integer('location_id')))
            ->select('id');

        // Expired stock that is still there is the most urgent of all.
        $rows = DB::query()
            ->fromSub(Balances::query(), 's')
            ->whereIn('s.location_id', $locations)
            ->where('s.quantity', '>', 0)
            ->where('s.expiry_date', '<=', $today->addDays($days)->format('Y-m-d'))
            ->orderBy('s.expiry_date')
            ->orderBy('s.batch_id')
            ->orderBy('s.location_id')
            ->get(['s.location_id', 's.batch_id', 's.quantity']);

        $places = Location::query()->with(['user', 'agent'])->findMany($rows->pluck('location_id')->unique())->keyBy('id');
        $batches = Batch::query()->with('item')->findMany($rows->pluck('batch_id')->unique())->keyBy('id');

        return new JsonResponse(['data' => $rows->map(function (object $row) use ($places, $batches, $today): array {
            $batch = $batches[$row->batch_id];

            return [
                'location' => new LocationRefResource($places[$row->location_id]),
                'item' => new ItemRefResource($batch->item),
                'batch' => new BatchRefResource($batch),
                'quantity' => (int) $row->quantity,
                'days_to_expiry' => (int) $today->diffInDays(CarbonImmutable::parse($batch->expiry_date)),
            ];
        })->all()]);
    }
}
