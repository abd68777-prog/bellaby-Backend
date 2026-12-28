<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ListMovementsRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\Location;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MovementController extends Controller
{
    public function __invoke(ListMovementsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $visible = Location::query()->visibleTo($viewer)->select('id');
        $locationIds = $this->filteredPlaces($request);

        $movements = $request->applyFilters(StockMovement::query())
            ->where(fn (Builder $query) => $query->whereIn('from_location_id', $visible)->orWhereIn('to_location_id', clone $visible))
            ->when($locationIds !== null, fn (Builder $query) => $query->where(fn (Builder $side) => $side
                ->whereIn('from_location_id', $locationIds)->orWhereIn('to_location_id', $locationIds)))
            ->with(['batch.item', 'fromLocation.user', 'fromLocation.agent', 'toLocation.user', 'toLocation.agent', 'user']);

        // The resources see the plain request, not this form request.
        request()->attributes->set('location_ids', $locationIds);

        return StockMovementResource::collection($request->paginate($movements));
    }

    /**
     * @return ?list<int> Null when the list is not filtered by place.
     */
    private function filteredPlaces(ListMovementsRequest $request): ?array
    {
        $filters = $request->safe();

        if (! $filters->has('location_id') && ! $filters->has('user_id')) {
            return null;
        }

        return Location::query()
            ->when($filters->has('location_id'), fn (Builder $query) => $query->whereKey($filters['location_id']))
            ->when($filters->has('user_id'), fn (Builder $query) => $query->ofUser((int) $filters['user_id']))
            ->pluck('id')
            ->map(intval(...))
            ->values()
            ->all();
    }
}
