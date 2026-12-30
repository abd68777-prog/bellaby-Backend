<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\DeliveryStatus;
use App\Enums\Department;
use App\Enums\Kpi;
use App\Enums\PlanMetric;
use App\Models\Customer;
use App\Models\Delivery;
use App\Support\BusinessCalendar;
use App\Support\Dashboards\CustomerActivity;
use App\Support\Money;
use App\Support\Plans\PlanActuals;
use App\Support\Plans\PlanInForce;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Collection;

final readonly class AgentKpis implements RoleKpis
{
    public function __construct(
        private CustomerActivity $activity,
        private BusinessCalendar $calendar,
        private PlanActuals $actuals,
    ) {}

    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        $activity = $this->activity->byAgent(Delivery::query(), $period->toDashboardCriteria());
        $payments = $this->payments($period);
        $customers = Customer::query()
            ->where('created_at', '<', $period->end)
            ->toBase()
            ->groupBy('agent_id')
            ->selectRaw('agent_id, COUNT(*) AS customers')
            ->pluck('customers', 'agent_id');
        $plan = PlanInForce::of(Department::Sales, $period->month);
        $sales = collect($this->actuals->sales($period->month))->groupBy('agent_id');
        $measures = [];

        foreach ($users as $user) {
            $active = $activity[$user->agent_id]['active'] ?? 0;

            // Whatever the region, as their target is that of all their rows.
            $sold = Money::sum($sales->get((int) $user->agent_id)?->pluck('value')->all() ?? []);

            $measures[$user->id] = [
                Kpi::SalesTarget->value => Measure::share($sold->toChartValue(), $user->agent_id === null ? 0 : $plan->total(PlanMetric::SalesValue, $user->agent_id) ?? 0),
                Kpi::PaymentsOnTime->value => Measure::share($payments[$user->agent_id]['on_time'] ?? 0, $payments[$user->agent_id]['due'] ?? 0),
                Kpi::ActiveCustomers->value => Measure::share($active, (int) ($customers[$user->agent_id] ?? 0)),
                Kpi::RepeatOrders->value => Measure::share($activity[$user->agent_id]['returning'] ?? 0, $active),
            ];
        }

        return $measures;
    }

    /**
     * The deliveries that fell due, and those of them confirmed as collected by
     * the end of the day they were expected on.
     *
     * @return array<int, array{due: int, on_time: int}> By the agent's id.
     */
    private function payments(ScoringPeriod $period): array
    {
        [$payments, $deadlines] = [[], []];
        $deliveries = Delivery::query()
            ->where('status', '!=', DeliveryStatus::Cancelled)
            ->whereBetween('expected_payment_date', [$period->firstDay, $period->lastFullDay])
            ->toBase()
            ->select(['agent_id', 'expected_payment_date', 'collected_at']);

        foreach ($deliveries->cursor() as $row) {
            $agentId = (int) $row->agent_id;
            $deadlines[$row->expected_payment_date] ??= $this->calendar->endOfDay($row->expected_payment_date)->format('Y-m-d H:i:s');
            $payments[$agentId] ??= ['due' => 0, 'on_time' => 0];
            $payments[$agentId]['due']++;
            $payments[$agentId]['on_time'] += $row->collected_at !== null && $row->collected_at < $deadlines[$row->expected_payment_date] ? 1 : 0;
        }

        return $payments;
    }
}
