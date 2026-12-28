<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ListDiscrepanciesRequest;
use App\Http\Resources\StockDiscrepancyResource;
use App\Models\Location;
use App\Models\StockDiscrepancy;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DiscrepancyController extends Controller
{
    public function __invoke(ListDiscrepanciesRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $discrepancies = $request->applyPeriod(StockDiscrepancy::query(), 'created_at')
            // Monitoring follows every difference; others those of their places.
            ->unless($viewer->can('flags.view'), fn (Builder $query) => $query->whereIn('location_id', Location::query()->visibleTo($viewer)->select('id')))
            ->when($request->filled('location_id'), fn (Builder $query) => $query->where('location_id', $request->integer('location_id')))
            ->with(['location.user', 'location.agent', 'item', 'batch']);

        return StockDiscrepancyResource::collection($request->paginate($discrepancies));
    }
}
