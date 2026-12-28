<?php

namespace App\Http\Controllers\Stock;

use App\Enums\BatchStatus;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\FefoRequest;
use App\Http\Resources\BatchRefResource;
use App\Models\Batch;
use App\Models\Location;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Stock\Balances;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class FefoController extends Controller
{
    public function __invoke(FefoRequest $request, #[CurrentUser] User $viewer, BusinessCalendar $calendar): JsonResponse
    {
        $locationId = $request->integer('location_id');

        // The contract names no 404: a place out of reach and one that is not there look alike.
        if (! Location::query()->visibleTo($viewer)->whereKey($locationId)->exists()) {
            throw new ApiException(ErrorCode::Forbidden);
        }

        $rows = DB::query()
            ->fromSub(Balances::query(), 's')
            ->join('batches as batch', 'batch.id', 's.batch_id')
            ->where('s.location_id', $locationId)
            ->where('s.item_id', $request->integer('item_id'))
            ->where('s.quantity', '>', 0)
            ->where('batch.status', BatchStatus::Active->value)
            ->where('s.expiry_date', '>=', $calendar->today())
            ->orderBy('s.expiry_date')
            ->orderBy('s.batch_id')
            ->get(['s.batch_id', 's.quantity']);

        $batches = Batch::query()->findMany($rows->pluck('batch_id'))->keyBy('id');
        $wanted = $request->integer('quantity');
        $suggestion = [];

        foreach ($rows as $row) {
            if ($wanted === 0) {
                break;
            }

            $taken = min($wanted, (int) $row->quantity);
            $suggestion[] = ['batch' => new BatchRefResource($batches[$row->batch_id]), 'quantity' => $taken];
            $wanted -= $taken;
        }

        return new JsonResponse(['data' => $suggestion, 'shortage' => $wanted]);
    }
}
