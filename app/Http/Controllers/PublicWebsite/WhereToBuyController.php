<?php

namespace App\Http\Controllers\PublicWebsite;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicWebsite\WhereToBuyRequest;
use App\Models\Agent;
use App\Models\Governorate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class WhereToBuyController extends Controller
{
    /**
     * The governorates that have an agency on the website, each with its own.
     */
    public function __invoke(WhereToBuyRequest $request): JsonResponse
    {
        $governorates = Governorate::query()
            ->whereHas('agents', fn (Builder $agents) => $agents->onSite())
            ->when($request->validated('governorate_id') !== null, fn (Builder $query) => $query->whereKey($request->validated('governorate_id')))
            ->with(['agents' => fn ($agents) => $agents->onSite()->orderBy('name')->orderBy('agents.id')])
            ->orderBy('name')
            ->get();

        return new JsonResponse(['data' => $governorates->map(fn (Governorate $governorate): array => [
            'governorate' => $governorate->only(['id', 'name']),
            // Never `phone`, which is for the company alone.
            'agents' => $governorate->agents->map(fn (Agent $agent): array => ['name' => $agent->name, 'phone' => $agent->site_phone])->all(),
        ])->all()]);
    }
}
