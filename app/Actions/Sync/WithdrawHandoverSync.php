<?php

namespace App\Actions\Sync;

use App\Actions\SaveWithdrawRequest;
use App\Enums\ErrorCode;
use App\Enums\FlagType;
use App\Enums\WithdrawStatus;
use App\Exceptions\ApiException;
use App\Models\WithdrawRequest;
use App\Models\WithdrawRequestLine;

/**
 * The representative hands back what a withdraw request asks for.
 */
final readonly class WithdrawHandoverSync implements SyncHandler
{
    public function __construct(private SaveWithdrawRequest $requests) {}

    public function references(array $record): array
    {
        return [];
    }

    public function handle(SyncContext $context, array $record): SyncOutcome
    {
        $data = SyncRules::check($record, [
            'withdraw_request_id' => ['required', 'integer'],
            'handed_at' => ['required', ...SyncRules::MOMENT],
            'lines' => ['nullable', 'array'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.actual_quantity' => ['required', 'integer', 'min:0'],
        ]);

        $request = WithdrawRequest::query()->lockForUpdate()->find($data['withdraw_request_id']);

        if ($request === null || $request->rep_id !== $context->rep->id) {
            SyncRules::refuse('withdraw_request_id');
        }

        if ($request->status === WithdrawStatus::HandedOver) {
            return SyncOutcome::duplicate($request->id);
        }

        if ($request->status === WithdrawStatus::Cancelled) {
            throw new ApiException(ErrorCode::WithdrawCancelled);
        }

        $short = $this->requests->handOverFromApp(
            $context->rep,
            $request,
            $this->quantities($request, $data['lines'] ?? []),
            SyncRules::moment($data['handed_at']),
        );

        return SyncOutcome::updated($request->id, $short ? [FlagType::StockDiscrepancy] : []);
    }

    /**
     * What comes back of each line. One the phone leaves out comes back whole.
     *
     * @param  list<array{line_id: int|string, actual_quantity: int|string}>  $given
     * @return array<int, int> By line.
     *
     * @throws ApiException When more comes back than was asked.
     */
    private function quantities(WithdrawRequest $request, array $given): array
    {
        $quantities = $request->lines->mapWithKeys(fn (WithdrawRequestLine $line): array => [$line->id => $line->requested_quantity])->all();

        foreach ($given as $index => $line) {
            $id = (int) $line['line_id'];

            if (! isset($quantities[$id])) {
                SyncRules::refuse("lines.{$index}.line_id");
            }

            if ((int) $line['actual_quantity'] > $quantities[$id]) {
                throw new ApiException(ErrorCode::WithdrawQuantityExceeds);
            }

            $quantities[$id] = (int) $line['actual_quantity'];
        }

        return $quantities;
    }
}
