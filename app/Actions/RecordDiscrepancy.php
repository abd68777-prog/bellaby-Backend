<?php

namespace App\Actions;

use App\Enums\DiscrepancySource;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\StockMovementRefType;
use App\Models\Batch;
use App\Models\Location;
use App\Models\StockDiscrepancy;
use App\Models\User;

/**
 * The one way a difference in stock is recorded: with a flag, so that
 * monitoring follows it.
 */
final readonly class RecordDiscrepancy
{
    public function __construct(private RaiseFlag $flags) {}

    /**
     * @param  ?User  $subject  Who answers for it. An agent without an account leaves nobody to flag.
     * @param  int  $refId  The record that showed it, of the kind its source names.
     */
    public function handle(?User $subject, Location $location, Batch $batch, int $expected, int $actual, DiscrepancySource $source, int $refId): StockDiscrepancy
    {
        [$refType, $details] = match ($source) {
            DiscrepancySource::StockCount => [StockMovementRefType::StockCount, ['source' => 'COUNT', 'count_id' => $refId]],
            DiscrepancySource::OfflineConflict => [StockMovementRefType::Visit, ['source' => 'SYNC']],
            DiscrepancySource::WithdrawOnBehalf,
            DiscrepancySource::WithdrawHandover => [StockMovementRefType::WithdrawRequest, ['source' => 'WITHDRAW', 'withdraw_request_id' => $refId]],
            DiscrepancySource::AgentReturn => [StockMovementRefType::AgentReturn, ['source' => 'AGENT_RETURN', 'agent_return_id' => $refId]],
        };

        $discrepancy = StockDiscrepancy::query()->create([
            'location_id' => $location->id,
            'item_id' => $batch->item_id,
            'batch_id' => $batch->id,
            'expected' => $expected,
            'actual' => $actual,
            'source' => $source,
            'ref_type' => $refType->value,
            'ref_id' => $refId,
        ]);

        if ($subject !== null) {
            $flag = $this->flags->handle($subject, FlagType::StockDiscrepancy, FlagRefType::StockDiscrepancy, $discrepancy->id, [
                'item' => $batch->item->name,
                'batch_no' => $batch->batch_no,
                'expected' => $expected,
                'actual' => $actual,
                'difference' => $actual - $expected,
                ...$details,
            ]);
            $discrepancy->update(['flag_id' => $flag->id]);
        }

        return $discrepancy;
    }
}
