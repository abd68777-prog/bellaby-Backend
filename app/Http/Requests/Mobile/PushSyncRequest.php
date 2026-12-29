<?php

namespace App\Http\Requests\Mobile;

use App\Enums\ErrorCode;
use App\Enums\SyncEntity;
use App\Exceptions\ApiException;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The contract's `SyncPushRequest`, checked only as a whole. Each record is
 * checked when it is taken, so that a bad one does not hold back the others.
 */
class PushSyncRequest extends FormRequest
{
    private const int MOST_RECORDS = 100;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [
            'device_time_epoch_ms' => ['required', 'integer', 'min:0', 'max:9999999999999'],
            'app_version' => ['required', 'string', 'max:20'],
        ];

        foreach (SyncEntity::cases() as $entity) {
            $list = $entity->listName();
            $rules[$list] = ['nullable', 'array'];
            $rules["{$list}.*"] = ['array'];
            // Without it there is no result to answer the record with.
            $rules["{$list}.*.client_uuid"] = ['required', 'uuid'];
        }

        return $rules;
    }

    /**
     * The records as the phone sent them, by the key of their list.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function records(): array
    {
        $records = [];

        foreach (SyncEntity::cases() as $entity) {
            $records[$entity->listName()] = array_values((array) $this->input($entity->listName(), []));
        }

        return $records;
    }

    /**
     * Before anything else, so that a huge push is not read through.
     *
     * @throws ApiException When it holds too many records.
     */
    protected function prepareForValidation(): void
    {
        $count = 0;

        foreach (SyncEntity::cases() as $entity) {
            $list = $this->input($entity->listName());
            $count += is_array($list) ? count($list) : 0;
        }

        if ($count > self::MOST_RECORDS) {
            throw new ApiException(ErrorCode::BatchTooLarge);
        }
    }
}
