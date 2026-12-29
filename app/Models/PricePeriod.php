<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An amount that applies to an item from a day until the next period starts.
 *
 * @property int $id
 * @property int $item_id
 * @property string $amount
 * @property string $starts_on Business date, Y-m-d.
 * @property int $created_by
 * @property User $creator
 */
#[Fillable(['item_id', 'amount', 'starts_on', 'created_by'])]
abstract class PricePeriod extends Model
{
    use Auditable;

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Without the amount: holders of `audit.view`, such as Monitoring, may not
     * see sale prices or unit costs.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return ['item_id' => $this->item_id, 'starts_on' => $this->starts_on];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['item_id' => 'integer', 'amount' => 'decimal:2'];
    }
}
