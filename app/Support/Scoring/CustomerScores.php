<?php

namespace App\Support\Scoring;

use App\Enums\DeliveryStatus;
use App\Models\CustomerReturn;
use App\Models\MonthlyCustomerScore;
use App\Support\BusinessCalendar;
use Illuminate\Support\Facades\DB;

/**
 * How each customer who received anything in a month compares to the others: by
 * the units they kept, how often they received, and how many items they took.
 * Each part is measured against the most that any customer had.
 */
final readonly class CustomerScores
{
    private const array WEIGHTS = ['quantity' => 50, 'deliveries_count' => 30, 'items_count' => 20];

    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * @return list<MonthlyCustomerScore> Not saved.
     */
    public function of(string $month): array
    {
        $returned = DB::table('customer_returns')
            ->whereIn('status', CustomerReturn::ACCEPTED)
            ->groupBy('delivery_line_id')
            ->selectRaw('delivery_line_id, SUM(quantity) AS quantity');
        $lines = DB::table('delivery_lines as line')
            ->join('deliveries as delivery', 'delivery.id', 'line.delivery_id')
            ->join('batches as batch', 'batch.id', 'line.batch_id')
            ->leftJoinSub($returned, 'returned', 'returned.delivery_line_id', 'line.id')
            ->where('delivery.status', '!=', DeliveryStatus::Cancelled)
            ->where('delivery.delivered_at', '>=', $this->calendar->startOfMonth($month))
            ->where('delivery.delivered_at', '<', $this->calendar->endOfMonth($month))
            ->where(fn ($kept) => $kept->whereNull('returned.quantity')->orWhereColumn('returned.quantity', '<', 'line.quantity'))
            ->groupBy('delivery.customer_id')
            ->orderBy('delivery.customer_id')
            ->selectRaw('delivery.customer_id, SUM(line.quantity - COALESCE(returned.quantity, 0)) AS quantity')
            ->selectRaw('COUNT(DISTINCT delivery.id) AS deliveries_count, COUNT(DISTINCT batch.item_id) AS items_count')
            ->get();
        $most = array_map(fn (string $part): int => max(1, (int) $lines->max($part)), array_combine(array_keys(self::WEIGHTS), array_keys(self::WEIGHTS)));
        $scores = [];

        foreach ($lines as $row) {
            $total = 0.0;

            foreach (self::WEIGHTS as $part => $weight) {
                $total += (int) $row->{$part} / $most[$part] * $weight;
            }

            $scores[] = new MonthlyCustomerScore([
                'customer_id' => (int) $row->customer_id,
                'month' => $month,
                'quantity' => (int) $row->quantity,
                'deliveries_count' => (int) $row->deliveries_count,
                'items_count' => (int) $row->items_count,
                'total' => (string) round($total, 2),
            ]);
        }

        return $scores;
    }
}
