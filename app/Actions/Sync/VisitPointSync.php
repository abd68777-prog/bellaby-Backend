<?php

namespace App\Actions\Sync;

use App\Actions\RaiseFlag;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\ListKey;
use App\Enums\SettingGroup;
use App\Enums\VisitPointStatus;
use App\Http\Requests\Auth\RequestOtpRequest;
use App\Models\Setting;
use App\Models\User;
use App\Models\VisitPoint;
use App\Support\ArabicName;
use App\Support\Geo;

/**
 * A place the representative added in the field. It can be visited at once;
 * monitoring looks at it afterwards.
 */
final readonly class VisitPointSync implements SyncHandler
{
    public function __construct(private RaiseFlag $flags) {}

    public function references(array $record): array
    {
        return [];
    }

    public function handle(SyncContext $context, array $record): SyncOutcome
    {
        $existing = VisitPoint::query()->where('client_uuid', $record['client_uuid'])->first();

        if ($existing !== null) {
            return $existing->created_by === $context->rep->id
                ? SyncOutcome::duplicate($existing->id, SyncOutcome::flagsOf(FlagRefType::VisitPoint, $existing->id))
                : SyncRules::refuse('client_uuid');
        }

        $data = SyncRules::check($record, [
            'type_id' => ['required', 'integer', SyncRules::entryOf(ListKey::VisitPointTypes)],
            'specialty_id' => ['nullable', 'integer', SyncRules::entryOf(ListKey::Specialties)],
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:'.RequestOtpRequest::PHONE_PATTERN],
            'governorate_id' => ['required', 'integer', 'exists:governorates,id'],
            'address' => ['nullable', 'string', 'max:500'],
            ...SyncRules::location('location'),
            'created_at_device' => ['required', ...SyncRules::MOMENT],
        ]);

        $point = new VisitPoint([
            'client_uuid' => $record['client_uuid'],
            'type_id' => (int) $data['type_id'],
            'specialty_id' => $data['specialty_id'] ?? null,
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'governorate_id' => (int) $data['governorate_id'],
            'address' => $data['address'] ?? null,
            'lat' => $data['location']['lat'],
            'lng' => $data['location']['lng'],
            'accuracy_m' => $data['location']['accuracy_m'],
            'is_mock' => (bool) ($data['location']['is_mock'] ?? false),
            'created_by' => $context->rep->id,
        ]);
        $point->created_at = SyncRules::moment($data['created_at_device']);
        $point->save();

        $this->flags->handle($context->rep, FlagType::NewVisitPoint, FlagRefType::VisitPoint, $point->id, ['visit_point_id' => $point->id]);
        $this->flagTwin($context->rep, $point);

        return SyncOutcome::created($point->id, SyncOutcome::flagsOf(FlagRefType::VisitPoint, $point->id));
    }

    /**
     * Flags the point when one close by has nearly its name, even if the
     * representative saw it and chose to add theirs: monitoring decides.
     */
    private function flagTwin(User $rep, VisitPoint $point): void
    {
        $range = (int) Setting::valuesOf(SettingGroup::General)['visit_range_m'];
        $latitude = $range / Geo::METERS_PER_DEGREE;
        $longitude = $latitude / max(cos(deg2rad($point->lat)), 0.01);

        $twin = VisitPoint::query()
            ->whereKeyNot($point->id)
            ->where('governorate_id', $point->governorate_id)
            ->where('status', VisitPointStatus::Active)
            ->whereBetween('lat', [$point->lat - $latitude, $point->lat + $latitude])
            ->whereBetween('lng', [$point->lng - $longitude, $point->lng + $longitude])
            ->get()
            ->map(fn (VisitPoint $other): array => [
                'other_point_id' => $other->id,
                'similarity' => round(ArabicName::similarity($point->name, $other->name), 2),
                'distance_m' => (int) round(Geo::distanceMeters($point->lat, $point->lng, $other->lat, $other->lng)),
            ])
            ->filter(fn (array $match): bool => $match['similarity'] >= ArabicName::SIMILAR_FROM && $match['distance_m'] <= $range)
            ->sortBy([['similarity', 'desc'], ['distance_m', 'asc']])
            ->first();

        if ($twin !== null) {
            $this->flags->handle($rep, FlagType::DuplicatePoint, FlagRefType::VisitPoint, $point->id, $twin);
        }
    }
}
