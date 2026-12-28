<?php

namespace App\Http\Controllers\Holidays;

use App\Actions\SaveHoliday;
use App\Http\Controllers\Controller;
use App\Http\Requests\Holidays\ListHolidaysRequest;
use App\Http\Requests\Holidays\StoreHolidayRequest;
use App\Http\Resources\HolidayResource;
use App\Models\Holiday;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class HolidayController extends Controller
{
    public function index(ListHolidaysRequest $request): AnonymousResourceCollection
    {
        $holidays = Holiday::query()
            ->with('creator')
            ->when($request->filled('year'), fn ($query) => $query->whereBetween('date', [$request->integer('year').'-01-01', $request->integer('year').'-12-31']))
            ->orderBy('date')
            ->get();

        return HolidayResource::collection($holidays);
    }

    public function store(StoreHolidayRequest $request, SaveHoliday $saveHoliday, #[CurrentUser] User $user): JsonResponse
    {
        $from = $request->validated('date');
        $holiday = $saveHoliday->create($user, $request->validated('name'), $from, $request->validated('to') ?? $from);

        return (new HolidayResource($holiday))->response()->setStatusCode(201);
    }

    public function destroy(Holiday $holiday, SaveHoliday $saveHoliday): Response
    {
        $saveHoliday->delete($holiday);

        return response()->noContent();
    }
}
