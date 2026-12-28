<?php

namespace App\Http\Controllers\Stock;

use App\Enums\LocationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ListBalancesRequest;
use App\Models\Location;
use App\Models\User;
use App\Support\Stock\BalanceLines;
use App\Support\Stock\Balances;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder as Places;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class BalanceController extends Controller
{
    public function __invoke(ListBalancesRequest $request, #[CurrentUser] User $viewer, BalanceLines $balanceLines): JsonResponse
    {
        $rows = $this->rows($request, $viewer);
        $lines = $balanceLines->of(collect($rows->items()), in_array('distributed_month', $request->validated('include', []), true));

        return new JsonResponse([
            'data' => $lines,
            'links' => [
                'first' => $rows->url(1),
                'last' => $rows->url($rows->lastPage()),
                'prev' => $rows->previousPageUrl(),
                'next' => $rows->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, \stdClass>
     */
    private function rows(ListBalancesRequest $request, User $viewer): LengthAwarePaginator
    {
        $filters = $request->safe();
        $term = $request->validated('q');

        $locations = Location::query()
            ->visibleTo($viewer)
            // Who may see the representatives' samples only.
            ->unless($viewer->canAny(['stock.view', 'batches.view', 'agent_stock.view']), fn (Places $query) => $query->where('type', LocationType::Rep))
            ->when($filters->has('location_id'), fn (Places $query) => $query->whereKey($filters['location_id']))
            ->when($filters->has('location_type'), fn (Places $query) => $query->where('type', $filters['location_type']))
            ->when($filters->has('user_id'), fn (Places $query) => $query->ofUser((int) $filters['user_id']))
            ->select('id');

        $lines = DB::query()
            ->fromSub(Balances::query($request->at()), 's')
            ->join('items as i', 'i.id', 's.item_id')
            ->join('batches as batch', 'batch.id', 's.batch_id')
            ->whereIn('s.location_id', $locations)
            ->when($filters->has('item_id'), fn (Builder $query) => $query->where('s.item_id', $filters['item_id']))
            ->when($filters->has('item_type'), fn (Builder $query) => $query->where('i.type', $filters['item_type']))
            ->when($filters->has('batch_id'), fn (Builder $query) => $query->where('s.batch_id', $filters['batch_id']))
            ->when($term !== null, fn (Builder $query) => $query->whereAny(['i.name', 'i.sku', 'batch.batch_no'], 'like', '%'.addcslashes((string) $term, '%_\\').'%'));

        if ($request->validated('group_by') === 'item') {
            $lines->groupBy('s.location_id', 's.item_id')->selectRaw(
                's.location_id, s.item_id, NULL AS batch_id, MIN(s.expiry_date) AS expiry_date, SUM(s.quantity) AS quantity, '
                .'SUM(s.in_transit_out) AS in_transit_out, SUM(s.held_for_damage) AS held_for_damage',
            );
        } else {
            $lines->select('s.*');
        }

        $paginator = DB::query()
            ->fromSub($lines, 'r')
            ->join('items as item', 'item.id', 'r.item_id')
            // A line with nothing available but something on hold still says where it is.
            ->unless($request->boolean('include_zero'), fn (Builder $query) => $query->where(fn (Builder $any) => $any
                ->where('r.quantity', '!=', 0)->orWhere('r.in_transit_out', '!=', 0)->orWhere('r.held_for_damage', '!=', 0)))
            ->select('r.*')
            ->orderBy('item.name')
            ->orderBy('r.item_id')
            ->orderBy('r.expiry_date')
            ->orderBy('r.batch_id')
            ->orderBy('r.location_id')
            ->paginate($request->perPage());

        return $paginator->appends($request->query());
    }
}
