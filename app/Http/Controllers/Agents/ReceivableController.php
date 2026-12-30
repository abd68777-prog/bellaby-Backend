<?php

namespace App\Http\Controllers\Agents;

use App\Http\Controllers\Controller;
use App\Http\Requests\Deliveries\ListReceivablesRequest;
use App\Http\Resources\UserResource;
use App\Models\Agent;
use App\Models\Delivery;
use App\Models\User;
use App\Support\Money;
use App\Support\Receivables;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class ReceivableController extends Controller
{
    public function index(ListReceivablesRequest $request, Receivables $receivables, #[CurrentUser] User $viewer): JsonResponse
    {
        [$from, $to] = $request->period();

        $deliveries = Delivery::query()
            ->visibleTo($viewer)
            ->when($request->filled('agent_id'), fn (Builder $query) => $query->where('deliveries.agent_id', $request->integer('agent_id')))
            ->when($request->filled('region_id'), fn (Builder $query) => $query->inRegion($request->integer('region_id')));
        $rows = $receivables->byAgent($deliveries, $from, $to);

        // An agent's account has its row even before its first delivery.
        if ($viewer->agent_id !== null && (! $request->filled('agent_id') || $request->integer('agent_id') === $viewer->agent_id)) {
            $rows += [$viewer->agent_id => [
                'due_value' => Money::of(0),
                'paid_value' => Money::of(0),
                'unpaid_value' => Money::of(0),
                'overdue_value' => Money::of(0),
                'overdue_deliveries' => 0,
                'due_soon_count' => 0,
            ]];
        }

        $agents = Agent::query()->with('governorates')->orderBy('name')->orderBy('id')->findMany(array_keys($rows));
        $sum = fn (string $key): Money => array_reduce($rows, fn (Money $total, array $row): Money => $total->plus($row[$key]), Money::of(0));

        return new JsonResponse([
            'data' => $agents->map(function (Agent $agent) use ($rows, $receivables): array {
                $row = $rows[$agent->id];

                return [
                    'agent' => ['id' => $agent->id, 'name' => $agent->name, 'governorates' => UserResource::governorates($agent)],
                    'due_value' => $row['due_value'],
                    'paid_value' => $row['paid_value'],
                    'collection_rate_pct' => $receivables->rate($row['paid_value'], $row['due_value']),
                    'overdue_value' => $row['overdue_value'],
                    'overdue_deliveries' => $row['overdue_deliveries'],
                ];
            })->values()->all(),
            'totals' => [
                'due_value' => $sum('due_value'),
                'paid_value' => $sum('paid_value'),
                'overdue_value' => $sum('overdue_value'),
                'collection_rate_pct' => $receivables->rate($sum('paid_value'), $sum('due_value')),
                'due_soon_count' => array_sum(array_column($rows, 'due_soon_count')),
            ],
        ]);
    }
}
