<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\EmploymentContract;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class SaveEmploymentContract
{
    /**
     * @param  array<string, mixed>  $input  Fields of the contract's `ContractInput`; the ones left out stay as they are.
     */
    public function handle(User $user, array $input): EmploymentContract
    {
        return DB::transaction(function () use ($user, $input): EmploymentContract {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $contract = EmploymentContract::query()->firstOrNew(['user_id' => $user->id])->fill($input);
            $changedFields = array_keys(Arr::except($contract->getDirty(), 'user_id'));
            $contract->save();

            if ($changedFields !== []) {
                // Holders of `audit.view` may not see contracts: names, no values.
                $user->recordAudit(AuditAction::UserUpdateContract, after: ['changed_fields' => $changedFields]);
            }

            return $contract;
        });
    }
}
