<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Resources\ItemRefResource;
use App\Models\Item;
use App\Models\Location;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Visit;
use App\Models\WithdrawRequest;
use App\Support\BusinessCalendar;
use App\Support\RepDay;
use App\Support\Stock\Balances;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * The app's first screen.
 */
class HomeController extends Controller
{
    public function __invoke(#[CurrentUser] User $rep, BusinessCalendar $calendar, RepDay $repDay): JsonResponse
    {
        $today = $calendar->today();
        $day = $repDay->of($rep);

        return new JsonResponse(['data' => [
            'work_date' => $today,
            'is_holiday' => $calendar->isDayOff($today),
            'open_session' => $day['open_session'],
            'visits_today' => Visit::query()->counted()
                ->where('rep_id', $rep->id)
                ->where('started_at', '>=', $calendar->startOfDay($today))
                ->where('started_at', '<', $calendar->endOfDay($today))
                ->count(),
            'balance_summary' => $this->balanceOf($rep),
            'pending_transfers' => Transfer::query()->awaitingReceiptBy($rep)->count(),
            'pending_withdraw_requests' => WithdrawRequest::query()->awaitingHandoverBy($rep)->count(),
            'unread_notifications' => $rep->unreadNotifications()->count(),
            'today_session' => $day['today_session'],
            'day_state' => $day['day_state'],
            'today_report_submitted' => $day['today_report_submitted'],
            'unreported_session' => $day['unreported_session'],
        ]]);
    }

    /**
     * What the representative's bag holds of each item. A negative total shows.
     *
     * @return list<array{item: ItemRefResource, quantity: int}>
     */
    private function balanceOf(User $rep): array
    {
        $totals = DB::query()
            ->fromSub(Balances::query(), 's')
            ->whereIn('s.location_id', Location::query()->select('id')->where('user_id', $rep->id))
            ->groupBy('s.item_id')
            ->selectRaw('s.item_id, SUM(s.quantity) AS quantity')
            ->pluck('quantity', 'item_id')
            ->map(fn (mixed $quantity): int => (int) $quantity)
            ->filter();

        return Item::query()->whereKey($totals->keys()->all())->orderBy('name')->orderBy('id')->get()
            ->map(fn (Item $item): array => ['item' => new ItemRefResource($item), 'quantity' => $totals[$item->id]])
            ->values()
            ->all();
    }
}
