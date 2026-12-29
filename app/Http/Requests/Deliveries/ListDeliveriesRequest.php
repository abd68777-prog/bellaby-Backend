<?php

namespace App\Http\Requests\Deliveries;

use App\Enums\DeliveryStatus;
use App\Http\Requests\ListRequest;
use App\Models\Delivery;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListDeliveriesRequest extends ListRequest
{
    /**
     * @param  Builder<Delivery>  $query
     * @return Builder<Delivery>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();
        $today = app(BusinessCalendar::class)->today();

        return $this->applyPeriod($query, 'delivered_at')
            ->when($this->validated('q') !== null, fn (Builder $query) => $this->search($query, (string) $this->validated('q')))
            ->when($filters->has('agent_id'), fn (Builder $query) => $query->where('deliveries.agent_id', $filters['agent_id']))
            ->when($filters->has('customer_id'), fn (Builder $query) => $query->where('customer_id', $filters['customer_id']))
            ->when($filters->has('status'), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters->has('payment_overdue'), fn (Builder $query) => $this->boolean('payment_overdue')
                ? $query->overdue()
                : $query->whereNot(fn (Builder $late) => $late->overdue()))
            ->when($filters->has('due_within_days'), fn (Builder $query) => $query->open()->whereBetween('expected_payment_date', [
                $today,
                CarbonImmutable::parse($today)->addDays((int) $filters['due_within_days'])->toDateString(),
            ]));
    }

    protected function sorts(): array
    {
        return [
            'delivered_at' => 'delivered_at',
            'expected_payment_date' => 'expected_payment_date',
            'overdue_first' => function (Builder $query): void {
                $open = array_column(Delivery::OPEN, 'value');

                // The late first, then those that fall due soonest.
                $query->orderByRaw('(status IN (?, ?) AND expected_payment_date < ?) DESC', [...$open, app(BusinessCalendar::class)->today()])
                    ->orderByRaw('(status IN (?, ?)) DESC', $open)
                    ->orderBy('expected_payment_date');
            },
        ];
    }

    protected function defaultSort(): string
    {
        return '-delivered_at';
    }

    protected function booleanFilters(): array
    {
        return ['payment_overdue'];
    }

    protected function filters(): array
    {
        return [
            'agent_id' => ['integer'],
            'customer_id' => ['integer'],
            'status' => [Rule::enum(DeliveryStatus::class)],
            'payment_overdue' => ['boolean'],
            'due_within_days' => ['integer', 'min:0', 'max:3650'],
        ];
    }

    /**
     * By reference, such as `DLV-000012`, or by the customer's name.
     *
     * @param  Builder<Delivery>  $query
     */
    private function search(Builder $query, string $term): void
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $any) use ($term, $like): void {
            $any->whereHas('customer', fn (Builder $customers) => $customers->where('name', 'like', $like));

            if (preg_match('/\A(?:DLV-?)?0*(\d{1,18})\z/i', trim($term), $match) === 1) {
                $any->orWhere('deliveries.id', (int) $match[1]);
            }
        });
    }
}
