<?php

namespace App\Support;

use App\Enums\BatchStatus;
use App\Enums\ListKey;
use App\Enums\SettingGroup;
use App\Enums\TransferStatus;
use App\Enums\VisitPointStatus;
use App\Enums\WithdrawStatus;
use App\Http\Resources\DailyReportResource;
use App\Http\Resources\HolidayResource;
use App\Http\Resources\ItemRefResource;
use App\Http\Resources\LeaveResource;
use App\Http\Resources\ListEntryResource;
use App\Http\Resources\MeResource;
use App\Http\Resources\MyVisitSummaryResource;
use App\Http\Resources\TaskResource;
use App\Http\Resources\TransferResource;
use App\Http\Resources\VisitPointResource;
use App\Http\Resources\WithdrawRequestResource;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\DailyReport;
use App\Models\Holiday;
use App\Models\Item;
use App\Models\Leave;
use App\Models\ListEntry;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Task;
use App\Models\TaskReassignment;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use App\Models\WithdrawRequest;
use App\Support\Stock\BalanceLines;
use App\Support\Stock\Balances;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * What a representative's phone keeps to work without a connection: the
 * contract's `SyncPullResponse`.
 *
 * Every list comes whole and replaces the one on the phone, except the visit
 * points, the only one long enough to send as what changed.
 */
final readonly class SyncPull
{
    /**
     * A change saved while the last pull was being read is sent again.
     */
    private const int OVERLAP_SECONDS = 5;

    private const int MY_VISITS_DAYS = 90;

    private const int DAILY_REPORTS = 30;

    public function __construct(
        private BusinessCalendar $calendar,
        private RepDay $repDay,
        private BalanceLines $balanceLines,
    ) {}

    /**
     * @param  ?CarbonImmutable  $since  The `server_time` of the phone's last pull.
     * @return array<string, mixed>
     */
    public function for(User $rep, ?CarbonImmutable $since): array
    {
        // Taken first: what changes from here on belongs to the next pull.
        $serverTime = CarbonImmutable::now();
        $changedSince = $this->changedSince($rep, $since);
        $day = $this->repDay->of($rep);
        $followUps = $this->followUps($rep);
        $today = $this->calendar->today();

        return [
            'server_time' => $serverTime->toIso8601ZuluString(),
            'full' => $changedSince === null,
            'data' => [
                'me' => new MeResource($rep),
                'settings' => $this->settings(),
                'lookups' => $this->lookups(),
                'holidays' => HolidayResource::collection(Holiday::query()->with('creator')->orderBy('date')->get()),
                'items' => ItemRefResource::collection(Item::query()->where('is_active', true)->orderBy('name')->orderBy('id')->get()),
                'balance' => $this->balance($rep),
                'suspended_batch_ids' => Batch::query()->where('status', BatchStatus::Suspended)->orderBy('id')->pluck('id')->all(),
                'visit_points' => VisitPointResource::collection($this->visitPoints($rep, $changedSince)),
                'customer_names' => Customer::query()
                    ->whereIn('governorate_id', $rep->governorates->modelKeys())
                    ->orderBy('name')
                    ->orderBy('id')
                    ->get(['id', 'name', 'governorate_id'])
                    ->map(fn (Customer $customer): array => $customer->only(['id', 'name', 'governorate_id']))
                    ->all(),
                'pending_transfers' => TransferResource::collection(
                    Transfer::query()->awaitingReceiptBy($rep)->with(Transfer::RELATIONS)->orderBy('created_at')->orderBy('id')->get(),
                ),
                'pending_withdraw_requests' => WithdrawRequestResource::collection(
                    WithdrawRequest::query()->awaitingHandoverBy($rep)->with(WithdrawRequest::RELATIONS)->orderBy('created_at')->orderBy('id')->get(),
                ),
                'leaves' => LeaveResource::collection(
                    Leave::query()->where('user_id', $rep->id)->with(Leave::RELATIONS)->orderByDesc('from_date')->orderByDesc('id')->get(),
                ),
                'open_session' => $day['open_session'],
                'tasks' => TaskResource::collection(
                    Task::query()->open()->where('assignee_id', $rep->id)->with(Task::RELATIONS)->orderBy('due_at')->orderBy('id')->get(),
                ),
                'follow_ups_today' => $followUps
                    ->where('follow_up_date', $today)
                    ->unique('visit_point_id')
                    ->map(fn (Visit $visit): array => ['visit_point_id' => $visit->visit_point_id, 'name' => $visit->visitPoint->name])
                    ->values()
                    ->all(),
                'today_session' => $day['today_session'],
                'day_state' => $day['day_state'],
                'unreported_session' => $day['unreported_session'],
                'daily_reports' => $this->dailyReports($rep),
                'my_visits' => $this->myVisits($rep),
                'follow_ups' => $followUps
                    ->map(fn (Visit $visit): array => [
                        'visit_point_id' => $visit->visit_point_id,
                        'name' => $visit->visitPoint->name,
                        'follow_up_date' => $visit->follow_up_date,
                        'from_visit_id' => $visit->id,
                    ])
                    ->values()
                    ->all(),
                'job_description' => $rep->roles->first()?->job_description,
            ],
            'deleted' => $this->deleted($rep, $changedSince),
        ];
    }

    /**
     * From when to send changes, or null to send everything: on the first pull,
     * and when the representative's governorates changed since the last one.
     */
    private function changedSince(User $rep, ?CarbonImmutable $since): ?CarbonImmutable
    {
        $from = $since?->subSeconds(self::OVERLAP_SECONDS);

        return $from !== null && $rep->scope_changed_at?->greaterThanOrEqualTo($from) === true ? null : $from;
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        $general = Setting::valuesOf(SettingGroup::General);

        return [
            'visit_range_m' => (int) $general['visit_range_m'],
            'visit_auto_close_hours' => (int) $general['visit_auto_close_hours'],
            'workday_hours' => (int) $general['workday_hours'],
            'min_app_version' => Setting::valuesOf(SettingGroup::AppVersion)['min_app_version'],
            'clock_skew_minutes' => (int) $general['clock_skew_minutes'],
            'max_payment_term_days' => (int) $general['max_payment_term_days'],
        ];
    }

    /**
     * The lists the app's forms choose from.
     *
     * @return array<string, mixed>
     */
    private function lookups(): array
    {
        $keys = [ListKey::VisitPointTypes, ListKey::Specialties, ListKey::VisitPurposes, ListKey::VisitOutcomes, ListKey::NotMetReasons];
        $entries = ListEntry::query()->whereIn('list_key', $keys)->where('is_active', true)->orderBy('position')->orderBy('id')->get()
            ->groupBy(fn (ListEntry $entry): string => $entry->list_key->value);
        $lists = [];

        foreach ($keys as $key) {
            $lists[$key->value] = ListEntryResource::collection($entries->get($key->value, new Collection));
        }

        return [
            ...$lists,
            'market_intel_fields' => MarketIntelFields::all(),
            'enum_labels' => EnumLabels::all(),
        ];
    }

    /**
     * The bag, line by batch, with what it still holds or owes.
     *
     * @return list<array<string, mixed>>
     */
    private function balance(User $rep): array
    {
        $rows = DB::query()
            ->fromSub(Balances::query(), 's')
            ->join('items as i', 'i.id', 's.item_id')
            ->whereIn('s.location_id', Location::query()->select('id')->where('user_id', $rep->id))
            ->where(fn ($any) => $any->where('s.quantity', '!=', 0)->orWhere('s.in_transit_out', '!=', 0)->orWhere('s.held_for_damage', '!=', 0))
            ->orderBy('i.name')
            ->orderBy('s.item_id')
            ->orderBy('s.expiry_date')
            ->orderBy('s.batch_id')
            ->select('s.*')
            ->get();

        return $this->balanceLines->of($rows, withDistributed: true);
    }

    /**
     * The active points of the representative's governorates; after the first
     * pull, those where the point or anything shown with it changed: a visit,
     * its customer and their agent, or a name it carries.
     *
     * @return Collection<int, VisitPoint>
     */
    private function visitPoints(User $rep, ?CarbonImmutable $changedSince): Collection
    {
        return VisitPoint::query()
            ->visibleTo($rep)
            ->withDetails($rep)
            ->where('visit_points.status', VisitPointStatus::Active)
            ->when($changedSince !== null, function (Builder $query) use ($changedSince): void {
                $changed = fn (Builder $related) => $related->where($related->qualifyColumn('updated_at'), '>=', $changedSince);

                $query->where(fn (Builder $any) => $any
                    ->where('visit_points.updated_at', '>=', $changedSince)
                    ->orWhereHas('visits', $changed)
                    ->orWhereHas('type', $changed)
                    ->orWhereHas('specialty', $changed)
                    ->orWhereHas('governorate', $changed)
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->where(fn (Builder $either) => $either
                        ->where('customers.updated_at', '>=', $changedSince)
                        ->orWhereHas('agent', $changed))));
            })
            ->orderBy('visit_points.id')
            ->get();
    }

    /**
     * The representative's appointments from today on, at points they still see.
     *
     * @return Collection<int, Visit>
     */
    private function followUps(User $rep): Collection
    {
        return Visit::query()
            ->counted()
            ->with('visitPoint')
            ->where('rep_id', $rep->id)
            ->where('follow_up_date', '>=', $this->calendar->today())
            ->whereHas('visitPoint', fn (Builder $points) => $points->visibleTo($rep)->where('status', VisitPointStatus::Active))
            ->orderBy('follow_up_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * The latest ones, whole every time, so that their rating and notes are
     * read without a connection.
     */
    private function dailyReports(User $rep): AnonymousResourceCollection
    {
        return DailyReportResource::collection(DailyReport::query()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'daily_reports.attendance_session_id')
            ->select('daily_reports.*')
            ->where('attendance_sessions.rep_id', $rep->id)
            ->with(DailyReport::RELATIONS)
            ->orderByDesc('attendance_sessions.work_date')
            ->orderByDesc('daily_reports.id')
            ->limit(self::DAILY_REPORTS)
            ->get());
    }

    /**
     * Rejected ones too: the representative sees what became of each.
     */
    private function myVisits(User $rep): AnonymousResourceCollection
    {
        $from = $this->calendar->startOfDay($this->calendar->today())->subDays(self::MY_VISITS_DAYS);

        return MyVisitSummaryResource::collection(Visit::query()
            ->with(['purpose', 'outcome', 'notMetReason'])
            ->where('rep_id', $rep->id)
            ->where('started_at', '>=', $from)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->get());
    }

    /**
     * What the phone holds and should drop. Nothing on a full pull, which
     * replaces everything.
     *
     * A representative's `received_at` is the time on their phone: a push that
     * arrives late (BE-37, second stage) can be older than `since`. The pending
     * lists come whole, so the phone still drops it.
     *
     * @return array<string, list<mixed>>
     */
    private function deleted(User $rep, ?CarbonImmutable $changedSince): array
    {
        $deleted = ['visit_points' => [], 'items' => [], 'transfers' => [], 'withdraw_requests' => [], 'tasks' => []];

        if ($changedSince === null) {
            return $deleted;
        }

        // Disabled or merged. A point never changes governorate.
        $deleted['visit_points'] = VisitPoint::query()
            ->visibleTo($rep)
            ->where('status', '!=', VisitPointStatus::Active)
            ->where('updated_at', '>=', $changedSince)
            ->orderBy('id')->pluck('id')->all();

        $deleted['items'] = Item::query()->where('is_active', false)->where('updated_at', '>=', $changedSince)
            ->orderBy('id')->pluck('id')->all();

        $deleted['transfers'] = Transfer::query()
            ->whereIn('to_location_id', Location::query()->select('id')->where('user_id', $rep->id))
            ->where('status', '!=', TransferStatus::InTransit)
            ->where(fn (Builder $when) => $when->where('received_at', '>=', $changedSince)->orWhere('cancelled_at', '>=', $changedSince))
            ->orderBy('id')->pluck('id')->all();

        $deleted['withdraw_requests'] = WithdrawRequest::query()
            ->where('rep_id', $rep->id)
            ->where('status', '!=', WithdrawStatus::Requested)
            ->where(fn (Builder $when) => $when->where('confirmed_at', '>=', $changedSince)->orWhere('cancelled_at', '>=', $changedSince))
            ->orderBy('id')->pluck('id')->all();

        // Closed, or given to someone else.
        $deleted['tasks'] = Task::query()
            ->where(fn (Builder $any) => $any
                ->where(fn (Builder $closed) => $closed->where('assignee_id', $rep->id)->whereNotIn('status', Task::OPEN)->where('updated_at', '>=', $changedSince))
                ->orWhere(fn (Builder $taken) => $taken->where('assignee_id', '!=', $rep->id)->whereIn('id', TaskReassignment::query()
                    ->select('task_id')->where('from_id', $rep->id)->where('created_at', '>=', $changedSince))))
            ->orderBy('id')->pluck('id')->all();

        return $deleted;
    }
}
