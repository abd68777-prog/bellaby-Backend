<?php

namespace App\Models;

use Database\Factories\DamageReportLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The damaged units of one batch.
 *
 * @property int $id
 * @property int $damage_report_id
 * @property int $batch_id
 * @property int $quantity
 * @property Batch $batch
 */
#[Fillable(['batch_id', 'quantity'])]
class DamageReportLine extends Model
{
    /** @use HasFactory<DamageReportLineFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['batch_id' => 'integer', 'quantity' => 'integer'];
    }
}
