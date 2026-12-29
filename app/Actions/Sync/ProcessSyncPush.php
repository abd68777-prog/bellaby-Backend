<?php

namespace App\Actions\Sync;

use App\Actions\RaiseFlag;
use App\Enums\ErrorCode;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\SettingGroup;
use App\Enums\SyncEntity;
use App\Enums\SyncStatus;
use App\Exceptions\ApiException;
use App\Models\Device;
use App\Models\Setting;
use App\Models\SyncBatch;
use App\Models\User;
use App\Support\AppRelease;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Takes the records the app kept while it could not send them, each on its own:
 * one that is refused undoes nothing of the others.
 */
final readonly class ProcessSyncPush
{
    private const int LOCK_SECONDS = 120;

    private const int WAIT_SECONDS = 30;

    private const int ATTEMPTS = 3;

    public function __construct(
        private Container $container,
        private RaiseFlag $flags,
    ) {}

    /**
     * A record that fails unexpectedly is left out of the results, and so is
     * what relies on it: the phone keeps them and sends them again.
     *
     * @param  array<string, list<array<string, mixed>>>  $records  By the key of their list in the request.
     * @param  int  $deviceTimeMs  The phone's clock when it sent them.
     * @return array<string, mixed> The contract's response.
     *
     * @throws ApiException When another push of the representative does not finish.
     */
    public function handle(User $rep, ?Device $device, string $appVersion, int $deviceTimeMs, array $records): array
    {
        try {
            // A retry of the phone may arrive while the first try still runs.
            return self::lockOf($rep)->block(
                self::WAIT_SECONDS,
                fn (): array => $this->take($rep, $device, $appVersion, $deviceTimeMs, $records),
            );
        } catch (LockTimeoutException) {
            throw new ApiException(ErrorCode::TooManyRequests, headers: ['Retry-After' => self::WAIT_SECONDS]);
        }
    }

    /**
     * Held while the representative's records are taken. A check that reads them
     * takes it too, so as not to judge a day that is half received.
     */
    public static function lockOf(User $rep): Lock
    {
        return Cache::lock("sync-push:{$rep->id}", self::LOCK_SECONDS);
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $records
     * @return array<string, mixed>
     */
    private function take(User $rep, ?Device $device, string $appVersion, int $deviceTimeMs, array $records): array
    {
        $now = CarbonImmutable::now();
        $differenceMs = $deviceTimeMs - (int) $now->getPreciseTimestamp(3);
        $allowedMs = (int) Setting::valuesOf(SettingGroup::General)['clock_skew_minutes'] * 60_000;
        $isSkewed = abs($differenceMs) > $allowedMs;
        $deviceTime = CarbonImmutable::createFromTimestampMs($deviceTimeMs, 'UTC');

        $batch = SyncBatch::query()->create([
            'rep_id' => $rep->id,
            'device_id' => $device?->id,
            'app_version' => $appVersion,
            // A clock far off would not fit the column.
            'device_time' => $deviceTime->between('2000-01-01', '2037-01-01') ? $deviceTime : $now,
            'received_at' => $now,
            'skew_minutes' => $isSkewed ? (int) round($differenceMs / 60_000) : null,
        ]);

        $results = $this->results(new SyncContext($rep, $batch), $records);

        if ($isSkewed) {
            $results = $this->flagClock($rep, $batch, $deviceTime, $now, $results);
        }

        $device?->forceFill([
            'last_sync_at' => $now,
            'app_version' => preg_match(AppRelease::VERSION_PATTERN, $appVersion) === 1 ? $appVersion : $device->app_version,
        ])->save();

        return [
            'server_time' => $now->toIso8601ZuluString(),
            'clock_skew_detected' => $isSkewed,
            'results' => $results,
            'clock_skew_minutes' => $batch->skew_minutes,
        ];
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $records
     * @return list<array<string, mixed>>
     */
    private function results(SyncContext $context, array $records): array
    {
        $results = [];
        $failed = [];

        foreach (SyncEntity::cases() as $entity) {
            $list = $records[$entity->listName()] ?? [];

            if ($entity === SyncEntity::Visit) {
                // A repeated visit is told by those that came before it.
                usort($list, fn (array $a, array $b): int => $this->startOf($a) <=> $this->startOf($b));
            }

            foreach ($list as $record) {
                $uuid = strtolower((string) $record['client_uuid']);
                $handler = $this->container->make($entity->handler());

                if ($this->reliesOn($handler->references($record), $failed)) {
                    $failed[$uuid] = true;

                    continue;
                }

                try {
                    $outcome = DB::transaction(fn (): SyncOutcome => $handler->handle($context, [...$record, 'client_uuid' => $uuid]), self::ATTEMPTS);
                } catch (ValidationException $exception) {
                    $outcome = SyncOutcome::rejected(ErrorCode::ValidationFailed, $exception->validator->errors()->first());
                } catch (ApiException $exception) {
                    $outcome = $this->refusal($exception);
                } catch (Throwable $exception) {
                    // Not the record's fault as far as anyone knows: it must not be dropped.
                    report($exception);
                    $failed[$uuid] = true;

                    continue;
                }

                $results[] = [
                    'entity' => $entity->value,
                    'client_uuid' => $uuid,
                    'status' => $outcome->status->value,
                    'id' => $outcome->id,
                    'flags' => array_map(fn (FlagType $flag): string => $flag->value, $outcome->flags),
                    'error' => $outcome->error === null ? null : ['code' => $outcome->error->value, 'message' => $outcome->message],
                ];
            }
        }

        return $results;
    }

    /**
     * One flag for the whole push, raised only when it brought something new:
     * a repeat of an earlier one adds nothing to look into.
     *
     * @param  list<array<string, mixed>>  $results
     * @return list<array<string, mixed>>
     */
    private function flagClock(User $rep, SyncBatch $batch, CarbonImmutable $deviceTime, CarbonImmutable $serverTime, array $results): array
    {
        $new = [SyncStatus::Created->value, SyncStatus::Updated->value];

        if (array_intersect(array_column($results, 'status'), $new) !== []) {
            DB::transaction(fn () => $this->flags->handle($rep, FlagType::ClockSkew, FlagRefType::SyncBatch, $batch->id, [
                'skew_minutes' => $batch->skew_minutes,
                'device_time' => $deviceTime->toIso8601ZuluString(),
                'server_time' => $serverTime->toIso8601ZuluString(),
            ]), self::ATTEMPTS);
        }

        return array_map(function (array $result): array {
            if ($result['status'] !== SyncStatus::Rejected->value) {
                $result['flags'][] = FlagType::ClockSkew->value;
            }

            return $result;
        }, $results);
    }

    /**
     * The contract's results carry few codes: anything else is a failed check.
     */
    private function refusal(ApiException $exception): SyncOutcome
    {
        $carried = [
            ErrorCode::TransferCancelled, ErrorCode::WithdrawCancelled, ErrorCode::WithdrawQuantityExceeds,
            ErrorCode::LeaveAlreadyDecided, ErrorCode::LeaveBeforeCurrentMonth, ErrorCode::ReportSessionNotFound,
        ];

        return SyncOutcome::rejected(
            in_array($exception->errorCode, $carried, true) ? $exception->errorCode : ErrorCode::ValidationFailed,
            $exception->getMessage(),
        );
    }

    /**
     * @param  list<mixed>  $references
     * @param  array<string, true>  $failed
     */
    private function reliesOn(array $references, array $failed): bool
    {
        foreach ($references as $reference) {
            if (is_string($reference) && isset($failed[strtolower($reference)])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $visit
     */
    private function startOf(array $visit): int
    {
        $start = $visit['started_at'] ?? null;

        return is_string($start) ? (int) strtotime($start) : 0;
    }
}
