<?php

namespace App\Http\Controllers\Stock;

use App\Enums\AuditAction;
use App\Enums\LocationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ListLocationsRequest;
use App\Http\Requests\Stock\StoreLocationRequest;
use App\Http\Resources\LocationResource;
use App\Models\Location;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class LocationController extends Controller
{
    private const array RELATIONS = ['user', 'agent.governorates', 'agentUser'];

    public function index(ListLocationsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $term = $request->validated('q');
        $like = '%'.addcslashes((string) $term, '%_\\').'%';

        $locations = Location::query()
            ->visibleTo($viewer)
            ->with(self::RELATIONS)
            ->when($request->filled('type'), fn (Builder $query) => $query->where('type', $request->validated('type')))
            ->when($request->filled('is_active'), fn (Builder $query) => $query->where('is_active', $request->boolean('is_active')))
            ->when($term !== null, fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('name', 'like', $like)
                ->orWhereRelation('user', 'name', 'like', $like)
                ->orWhereRelation('agent', 'name', 'like', $like)
                ->orWhereRelation('agentUser', 'name', 'like', $like)))
            ->orderByRaw('FIELD(type, ?, ?, ?)', array_column(LocationType::cases(), 'value'))
            ->orderBy('id')
            ->get();

        return LocationResource::collection($locations);
    }

    public function store(StoreLocationRequest $request): JsonResponse
    {
        $location = DB::transaction(function () use ($request): Location {
            $location = Location::query()->create(['type' => LocationType::Warehouse, 'name' => $request->validated('name')]);
            $location->recordAudit(AuditAction::LocationCreate, after: $location->auditSnapshot());

            return $location;
        });

        return (new LocationResource($location->load(self::RELATIONS)))->response()->setStatusCode(201);
    }
}
