<?php

namespace App\Models;

use Database\Factories\MonthlyCustomerScoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a customer scored in a closed month.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $month Y-m.
 * @property int $quantity Without what was returned.
 * @property int $deliveries_count
 * @property int $items_count
 * @property string $total 0 to 100.
 * @property Customer $customer
 */
#[Fillable(['customer_id', 'month', 'quantity', 'deliveries_count', 'items_count', 'total'])]
class MonthlyCustomerScore extends Model
{
    /** @use HasFactory<MonthlyCustomerScoreFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['total' => 'decimal:2'];
    }
}
