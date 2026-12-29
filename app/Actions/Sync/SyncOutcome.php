<?php

namespace App\Actions\Sync;

use App\Enums\ErrorCode;
use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\SyncStatus;
use App\Models\Flag;

/**
 * What became of one record.
 */
final readonly class SyncOutcome
{
    /**
     * @param  ?int  $id  Of the record on the server.
     * @param  list<FlagType>  $flags  Raised on it.
     */
    private function __construct(
        public SyncStatus $status,
        public ?int $id = null,
        public array $flags = [],
        public ?ErrorCode $error = null,
        public ?string $message = null,
    ) {}

    /**
     * @param  list<FlagType>  $flags
     */
    public static function created(int $id, array $flags = []): self
    {
        return new self(SyncStatus::Created, $id, $flags);
    }

    /**
     * @param  list<FlagType>  $flags
     */
    public static function updated(int $id, array $flags = []): self
    {
        return new self(SyncStatus::Updated, $id, $flags);
    }

    /**
     * The server has it already.
     *
     * @param  list<FlagType>  $flags
     * @param  ?ErrorCode  $error  Why, where the contract names a code for it.
     */
    public static function duplicate(int $id, array $flags = [], ?ErrorCode $error = null): self
    {
        return new self(SyncStatus::Duplicate, $id, $flags, $error, $error?->message());
    }

    public static function rejected(ErrorCode $error, ?string $message = null): self
    {
        return new self(SyncStatus::Rejected, error: $error, message: $message ?? $error->message());
    }

    /**
     * The types of the flags a record carries, but for those whose cause is gone.
     *
     * @return list<FlagType>
     */
    public static function flagsOf(FlagRefType $refType, int $refId): array
    {
        return array_values(Flag::query()->about($refType, $refId)->where('status', '!=', FlagStatus::AutoCleared)->orderBy('id')->get()
            ->map(fn (Flag $flag): FlagType => $flag->type)->all());
    }
}
