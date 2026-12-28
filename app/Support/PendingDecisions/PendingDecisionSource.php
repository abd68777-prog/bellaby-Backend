<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * One kind of record that waits for a decision. List the class in
 * config/decisions.php.
 *
 * @template TModel of Model
 */
abstract class PendingDecisionSource
{
    abstract public function kind(): PendingDecisionKind;

    /**
     * The permission that allows the decision. Nobody else sees the records.
     */
    abstract public function permission(): string;

    /**
     * The contract's code of the screen where the decision is made.
     */
    abstract public function screen(): string;

    /**
     * The column that holds when the record began to wait.
     */
    abstract protected function waitingSinceColumn(): string;

    /**
     * The records that wait for this user: within their scope, and without
     * their own when they act by a delegation.
     *
     * @return Builder<TModel>
     */
    abstract protected function waitingFor(User $user): Builder;

    /**
     * @param  TModel  $record
     * @return array{title: string, requested_by: ?User, meta: array<string, mixed>, due_at: ?CarbonImmutable}
     */
    abstract protected function describe(Model $record): array;

    /**
     * The `kind`, `ref_id` and `waiting_since` of every record.
     */
    final public function rowsFor(User $user): QueryBuilder
    {
        $query = $this->waitingFor($user);
        $model = $query->getModel();

        // Only these three, whatever the source selects for its descriptions:
        // every part of the union must have the same columns.
        return $query->toBase()
            ->select([
                $model->getQualifiedKeyName().' as ref_id',
                $model->qualifyColumn($this->waitingSinceColumn()).' as waiting_since',
            ])
            ->selectRaw('? as kind', [$this->kind()->value]);
    }

    /**
     * The descriptions by key, without the records decided meanwhile.
     *
     * @param  list<int>  $ids
     * @return array<int, array{title: string, requested_by: ?User, meta: array<string, mixed>, due_at: ?CarbonImmutable}>
     */
    final public function describeMany(User $user, array $ids): array
    {
        $descriptions = [];

        foreach ($this->waitingFor($user)->whereKey($ids)->get() as $record) {
            $descriptions[$record->getKey()] = $this->describe($record);
        }

        return $descriptions;
    }
}
