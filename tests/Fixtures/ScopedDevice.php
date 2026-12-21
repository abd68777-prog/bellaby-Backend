<?php

namespace Tests\Fixtures;

use App\Auth\DataScope;
use App\Models\Concerns\HasDataScope;
use App\Models\Device;
use Illuminate\Database\Eloquent\Builder;

/**
 * A record that belongs to a representative.
 */
class ScopedDevice extends Device
{
    use HasDataScope;

    protected $table = 'devices';

    protected function applyDataScope(Builder $query, DataScope $scope): void
    {
        $scope->limitByRep($query);
    }
}
