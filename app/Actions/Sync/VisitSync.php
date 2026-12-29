<?php

namespace App\Actions\Sync;

use App\Actions\AttachVisitPhoto;
use App\Actions\FinishVisit;
use App\Actions\RaiseFlag;
use App\Actions\UnflagVisit;
use App\Enums\CloseSource;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\InterestLevel;
use App\Enums\ItemType;
use App\Enums\ListKey;
use App\Enums\PhotoStatus;
use App\Enums\SettingGroup;
use App\Enums\StockMovementRefType;
use App\Enums\UploadPurpose;
use App\Enums\VisitEndSource;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitVerification;
use App\Models\AttendanceSession;
use App\Models\Batch;
use App\Models\Flag;
use App\Models\Setting;
use App\Models\StockDiscrepancy;
use App\Models\Upload;
use App\Models\Visit;
use App\Models\VisitPoint;
use App\Support\BusinessCalendar;
use App\Support\Geo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * A visit: sent while it runs, then again when it ends. The second time
 * finishes it, and nothing changes it after. One the server ended for want of
 * that second time still takes it, however late.
 */
final readonly class VisitSync implements SyncHandler
{
    /**
     * The lists of the request that hand something out, and the kind of each.
     */
    private const array GIVEN = ['samples' => ItemType::Sample, 'promo_materials' => ItemType::Promo];

    public function __construct(
        private FinishVisit $finish,
        private RaiseFlag $flags,
        private AttachVisitPhoto $photos,
        private UnflagVisit $unflag,
        private BusinessCalendar $calendar,
    ) {}

    public function references(array $record): array
    {
        return [$record['session_client_uuid'] ?? null, $record['visit_point_client_uuid'] ?? null];
    }

    public function handle(SyncContext $context, array $record): SyncOutcome
    {
        $existing = Visit::query()->where('client_uuid', $record['client_uuid'])->lockForUpdate()->first();

        if ($existing !== null && $existing->rep_id !== $context->rep->id) {
            SyncRules::refuse('client_uuid');
        }

        $closedByServer = $existing?->end_source === VisitEndSource::AutoServer;

        // Nothing changes a visit the phone finished: its stock has moved.
        if ($existing !== null && $existing->ended_at !== null && ! $closedByServer) {
            return $this->duplicate($existing);
        }

        $data = SyncRules::check($record, $this->rules());

        if ($existing !== null && ($data['ended_at'] ?? null) === null) {
            return $this->duplicate($existing);
        }

        $session = AttendanceSession::query()
            ->where(['client_uuid' => $data['session_client_uuid'], 'rep_id' => $context->rep->id])
            ->lockForUpdate()
            ->first() ?? SyncRules::refuse('session_client_uuid');
        $point = $this->pointOf($data);
        $lines = $this->linesOf($data);
        $general = Setting::valuesOf(SettingGroup::General);

        $visit = $existing ?? new Visit([
            'client_uuid' => $record['client_uuid'],
            'rep_id' => $context->rep->id,
            'range_m_used' => (int) $general['visit_range_m'],
            'received_at' => now(),
            'sync_batch_id' => $context->batch->id,
        ]);

        $startedAt = SyncRules::moment($data['started_at']);
        // A clock set back must not end the visit before it began.
        $endedAt = isset($data['ended_at']) ? SyncRules::moment($data['ended_at'])->max($startedAt) : null;
        $end = $data['end_location'] ?? null;

        $visit->fill([
            'attendance_session_id' => $session->id,
            'visit_point_id' => $point->id,
            'started_at' => $startedAt,
            'start_lat' => $data['start_location']['lat'],
            'start_lng' => $data['start_location']['lng'],
            'start_accuracy_m' => $data['start_location']['accuracy_m'],
            'start_is_mock' => (bool) ($data['start_location']['is_mock'] ?? false),
            'ended_at' => $endedAt,
            'end_lat' => $end['lat'] ?? null,
            'end_lng' => $end['lng'] ?? null,
            'end_accuracy_m' => $end['accuracy_m'] ?? null,
            'end_is_mock' => $end === null ? null : (bool) ($end['is_mock'] ?? false),
            'end_source' => $endedAt === null ? null : ($data['end_source'] ?? VisitEndSource::Manual),
            'distance_m' => round(Geo::distanceMeters($point->lat, $point->lng, (float) $data['start_location']['lat'], (float) $data['start_location']['lng']), 1),
            'met' => (bool) $data['met'],
            'met_person' => $data['met_person'] ?? null,
            'purpose_id' => (int) $data['purpose_id'],
            'outcome_id' => $data['outcome_id'] ?? null,
            'not_met_reason_id' => $data['not_met_reason_id'] ?? null,
            'interest_level' => $data['interest_level'] ?? null,
            'custom_outcome' => $data['custom_outcome'] ?? null,
            'objections' => $data['objections'] ?? null,
            'follow_up_date' => $data['follow_up_date'] ?? null,
            'next_action' => $data['next_action'] ?? null,
            'notes' => $data['notes'] ?? null,
            'photo_status' => $this->photoStatus($context, $visit, (bool) ($data['has_photo'] ?? false)),
        ])->save();

        if ($visit->wasRecentlyCreated || $visit->wasChanged('visit_point_id')) {
            // It may have been refused since it was read. Its new visit holds
            // it from here on, so a later refusal finds the visit.
            $point = VisitPoint::query()->sharedLock()->findOrFail($point->id);
        }

        $visit->discussedItems()->sync(array_unique($data['discussed_item_ids'] ?? []));
        // Those sent while it ran give way to what it ended with.
        $visit->items()->delete();
        $visit->items()->createMany($lines);

        if ($endedAt !== null) {
            $this->finish->handle($context->rep, $visit);
        }

        $this->check($context, $visit, $point, $general);

        if ($existing !== null) {
            $this->settle($visit, $closedByServer);
        }

        // A day the system closed ends at the last thing done in it, however
        // late the phone says what that was.
        if ($session->close_source === CloseSource::Auto) {
            $session->update(['ended_at' => $session->lastActivityAt($this->calendar)]);
        }

        // The upload may have been saved while this was not yet visible to it.
        DB::afterCommit(fn () => $this->photos->handle($context->rep->id, (string) $visit->client_uuid));

        return $existing === null
            ? SyncOutcome::created($visit->id, $this->flagsOf($visit))
            : SyncOutcome::updated($visit->id, $this->flagsOf($visit));
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $given = [];

        foreach (array_keys(self::GIVEN) as $list) {
            $given[$list] = ['nullable', 'array', 'max:50'];
            $given["{$list}.*.item_id"] = ['required', 'integer'];
            $given["{$list}.*.batch_id"] = ['required', 'integer'];
            $given["{$list}.*.quantity"] = ['required', 'integer', 'between:1,100000'];
        }

        return [
            'session_client_uuid' => ['required', 'uuid'],
            'visit_point_id' => ['required_without:visit_point_client_uuid', 'nullable', 'integer'],
            'visit_point_client_uuid' => ['nullable', 'uuid'],
            'started_at' => ['required', ...SyncRules::MOMENT],
            ...SyncRules::location('start_location'),
            'ended_at' => ['nullable', ...SyncRules::MOMENT],
            ...SyncRules::location('end_location', required: false),
            'end_source' => ['nullable', Rule::enum(VisitEndSource::class)->except(VisitEndSource::AutoServer)],
            'met' => ['required', 'boolean'],
            'met_person' => ['nullable', 'string', 'max:150'],
            'purpose_id' => ['required', 'integer', SyncRules::entryOf(ListKey::VisitPurposes)],
            'outcome_id' => ['nullable', 'integer', SyncRules::entryOf(ListKey::VisitOutcomes)],
            'not_met_reason_id' => ['nullable', 'integer', SyncRules::entryOf(ListKey::NotMetReasons)],
            'discussed_item_ids' => ['nullable', 'array', 'max:100'],
            'discussed_item_ids.*' => ['integer', 'exists:items,id'],
            'interest_level' => ['nullable', Rule::enum(InterestLevel::class)],
            'custom_outcome' => ['nullable', 'string', 'max:500'],
            'objections' => ['nullable', 'string', 'max:1000'],
            'follow_up_date' => ['nullable', 'date_format:Y-m-d'],
            'next_action' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'has_photo' => ['nullable', 'boolean'],
            ...$given,
        ];
    }

    /**
     * The point as it is now: a merged one leads to the one that stayed. One
     * disabled or moved out of reach since the visit still takes it.
     *
     * @param  array<string, mixed>  $data
     */
    private function pointOf(array $data): VisitPoint
    {
        $point = isset($data['visit_point_id'])
            ? VisitPoint::query()->find($data['visit_point_id'])
            : VisitPoint::query()->where('client_uuid', $data['visit_point_client_uuid'])->first();

        if ($point === null) {
            SyncRules::refuse('visit_point_id');
        }

        return $point->merged_into_id === null ? $point : VisitPoint::query()->findOrFail($point->merged_into_id);
    }

    /**
     * What was handed out, one line by batch.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{item_id: int, batch_id: int, quantity: int}>
     */
    private function linesOf(array $data): array
    {
        $lines = [];

        foreach (self::GIVEN as $list => $type) {
            foreach ($data[$list] ?? [] as $index => $given) {
                $batch = Batch::query()->with('item')->find($given['batch_id']);

                if ($batch === null || $batch->item_id !== (int) $given['item_id'] || $batch->item->type !== $type) {
                    SyncRules::refuse("{$list}.{$index}.batch_id");
                }

                $lines[$batch->id] = [
                    'item_id' => $batch->item_id,
                    'batch_id' => $batch->id,
                    'quantity' => (int) $given['quantity'] + ($lines[$batch->id]['quantity'] ?? 0),
                ];
            }
        }

        return array_values($lines);
    }

    /**
     * A photo uploads on its own, before the visit or after it.
     */
    private function photoStatus(SyncContext $context, Visit $visit, bool $hasPhoto): PhotoStatus
    {
        $uploaded = Upload::query()
            ->where(['visit_client_uuid' => $visit->client_uuid, 'user_id' => $context->rep->id, 'purpose' => UploadPurpose::VisitPhoto])
            ->exists();

        return match (true) {
            $uploaded => PhotoStatus::Uploaded,
            $hasPhoto => PhotoStatus::Pending,
            default => PhotoStatus::None,
        };
    }

    /**
     * Raises what monitoring should look into. A flagged visit waits for its
     * decision; one already decided keeps it.
     *
     * @param  array<string, mixed>  $general  The general settings.
     */
    private function check(SyncContext $context, Visit $visit, VisitPoint $point, array $general): void
    {
        $raised = [];
        $raise = function (FlagType $type, array $details) use ($context, $visit, &$raised): Flag {
            return $raised[] = $this->flags->handle($context->rep, $type, FlagRefType::Visit, $visit->id, $details);
        };

        if ($visit->distance_m > $visit->range_m_used) {
            $raise(FlagType::OutOfRange, ['distance_m' => (int) round((float) $visit->distance_m), 'range_m' => $visit->range_m_used]);
        }

        if ($visit->start_is_mock || $visit->end_is_mock) {
            $raise(FlagType::MockLocation, ['provider' => null]);
        }

        $previous = Visit::query()
            ->counted()
            ->whereKeyNot($visit->id)
            ->where(['rep_id' => $visit->rep_id, 'visit_point_id' => $visit->visit_point_id])
            ->whereBetween('started_at', [$visit->started_at->subDays((int) $general['duplicate_visit_window_days']), $visit->started_at])
            ->orderByDesc('started_at')
            ->first();

        if ($previous !== null) {
            $raise(FlagType::DuplicateVisit, ['previous_visit_id' => $previous->id, 'previous_started_at' => $previous->started_at->toIso8601ZuluString()]);
        }

        if ($visit->end_source === VisitEndSource::AutoDevice) {
            $details = ['source' => VisitEndSource::AutoDevice->value, 'hours' => (int) $general['visit_auto_close_hours']];
            // The server may have closed it first: the phone's account stands.
            $raise(FlagType::AutoClosed, $details)->update(['details' => $details]);
        }

        $isSuspect = $raised !== [] || $point->review_state === VisitPointReviewState::Rejected;

        if ($isSuspect && $visit->verification_status === VisitVerification::Ok && $visit->decided_at === null) {
            $visit->update(['verification_status' => VisitVerification::Flagged]);
        }
    }

    /**
     * Takes back the flags that ending the visit answered.
     */
    private function settle(Visit $visit, bool $closedByServer): void
    {
        $answered = [
            // The phone ended it itself after all.
            ...($closedByServer && $visit->end_source !== VisitEndSource::AutoDevice ? [FlagType::AutoClosed] : []),
            ...($visit->photo_status !== PhotoStatus::Pending ? [FlagType::PhotoPending] : []),
        ];

        Flag::autoClear(Flag::query()->about(FlagRefType::Visit, $visit->id)->whereIn('type', $answered));
        $this->unflag->handle($visit);
    }

    private function duplicate(Visit $visit): SyncOutcome
    {
        return SyncOutcome::duplicate($visit->id, $this->flagsOf($visit));
    }

    /**
     * The visit's own, and the one about its stock.
     *
     * @return list<FlagType>
     */
    private function flagsOf(Visit $visit): array
    {
        $short = StockDiscrepancy::query()->where(['ref_type' => StockMovementRefType::Visit->value, 'ref_id' => $visit->id])->whereNotNull('flag_id')->exists();

        return [...SyncOutcome::flagsOf(FlagRefType::Visit, $visit->id), ...($short ? [FlagType::StockDiscrepancy] : [])];
    }
}
