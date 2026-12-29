<?php

namespace App\Support;

use App\Enums\FlagRefType;
use App\Http\Resources\UserRefResource;
use App\Models\AttendanceSession;
use App\Models\Flag;
use App\Models\StockDiscrepancy;
use App\Models\SyncBatch;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * The summary a flag carries of the record it is about: the contract's
 * `Flag.ref`, ready to show. It tells no costs.
 *
 * @phpstan-type FlagRef array{title: string, owner: ?UserRefResource, occurred_at: ?string, fields: list<array{label: string, value: string}>}
 */
final readonly class FlagRefs
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * Those of a page of flags. The records of each kind are read together.
     *
     * @param  Collection<int, Flag>  $flags  With `subject` loaded.
     * @return array<int, FlagRef> By flag.
     */
    public function for(Collection $flags): array
    {
        $refs = [];

        foreach ($flags->groupBy(fn (Flag $flag): string => $flag->ref_type->value) as $type => $group) {
            $records = $this->records(FlagRefType::from($type), array_values($group->pluck('ref_id')->unique()->all()));

            foreach ($group as $flag) {
                $refs[$flag->id] = $this->of($flag, $records[$flag->ref_id] ?? null);
            }
        }

        return $refs;
    }

    /**
     * @param  Visit  $visit  With `rep` and `visitPoint.type` loaded.
     * @return FlagRef
     */
    public function ofVisit(Visit $visit): array
    {
        $minutes = $visit->durationMinutes();

        return $this->ref("زيارة {$visit->visitPoint->name} — {$this->calendar->dateOf($visit->started_at)}", $visit->rep, $visit->started_at, [
            'نوع الجهة' => $visit->visitPoint->type->name,
            'المدة' => $minutes === null ? null : "{$minutes} دقيقة",
            'البعد عن الجهة' => $visit->distance_m === null ? null : ((int) round($visit->distance_m)).' م',
        ]);
    }

    /**
     * @param  AttendanceSession  $session  With `rep` loaded.
     * @return FlagRef
     */
    public function ofSession(AttendanceSession $session): array
    {
        return $this->ref("دوام {$session->rep->name} — {$session->work_date}", $session->rep, $session->started_at, [
            'البداية' => $this->calendar->timeOf($session->started_at),
            'النهاية' => $session->ended_at === null ? null : $this->calendar->timeOf($session->ended_at),
        ]);
    }

    /**
     * @return FlagRef
     */
    private function of(Flag $flag, Visit|AttendanceSession|VisitPoint|StockDiscrepancy|SyncBatch|User|null $record): array
    {
        return match (true) {
            $record instanceof Visit => $this->ofVisit($record),
            $record instanceof AttendanceSession => $this->ofSession($record),
            $record instanceof VisitPoint => $this->ref("جهة {$record->name}", $record->creator, $record->created_at, [
                'النوع' => $record->type->name,
                'المحافظة' => $record->governorate->name,
                'العنوان' => $record->address,
            ]),
            $record instanceof StockDiscrepancy => $this->ref("فرق {$record->item->name} — {$record->location->displayName()}", $record->location->user ?? $record->location->agentUser, $record->created_at, [
                'الدفعة' => $record->batch?->batch_no,
                'المتوقع' => (string) $record->expected,
                'الفعلي' => (string) $record->actual,
            ]),
            $record instanceof SyncBatch => $this->ref("مزامنة {$flag->subject->name} — {$this->calendar->dateOf($record->received_at)}", $flag->subject, $record->received_at, [
                'فرق الساعة' => $record->skew_minutes === null ? null : "{$record->skew_minutes} دقيقة",
                'إصدار التطبيق' => $record->app_version,
            ]),
            // A day missed, which has no moment of its own.
            $record instanceof User => $this->ref("غياب {$record->name} — {$flag->occurrence}", $record, null, []),
            // Flags hold no foreign key to what they are about.
            default => $this->ref($flag->type->label(), $flag->subject, null, []),
        };
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, Visit|AttendanceSession|VisitPoint|StockDiscrepancy|SyncBatch|User>
     */
    private function records(FlagRefType $type, array $ids): array
    {
        $query = match ($type) {
            FlagRefType::Visit => Visit::query()->with(['rep', 'visitPoint.type']),
            FlagRefType::AttendanceSession => AttendanceSession::query()->with('rep'),
            FlagRefType::VisitPoint => VisitPoint::query()->with(['creator', 'type', 'governorate']),
            FlagRefType::StockDiscrepancy => StockDiscrepancy::query()->with(['location.user', 'location.agent', 'location.agentUser', 'item', 'batch']),
            FlagRefType::SyncBatch => SyncBatch::query(),
            FlagRefType::User => User::query(),
        };

        return $query->findMany($ids)->keyBy('id')->all();
    }

    /**
     * @param  array<string, ?string>  $fields  By label; those without a value are left out.
     * @return FlagRef
     */
    private function ref(string $title, ?User $owner, ?DateTimeInterface $occurredAt, array $fields): array
    {
        $shown = array_filter($fields, fn (?string $value): bool => $value !== null && $value !== '');

        return [
            'title' => $title,
            'owner' => $owner === null ? null : new UserRefResource($owner),
            'occurred_at' => $occurredAt === null ? null : CarbonImmutable::instance($occurredAt)->toIso8601ZuluString(),
            'fields' => array_map(fn (string $label, string $value): array => ['label' => $label, 'value' => $value], array_keys($shown), $shown),
        ];
    }
}
