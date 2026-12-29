<?php

namespace App\Http\Requests\Mobile;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class PullSyncRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'since' => ['nullable', 'date'],
        ];
    }

    /**
     * The `server_time` of the app's last pull, if it had one.
     */
    public function since(): ?CarbonImmutable
    {
        $since = $this->validated('since');

        return $since === null ? null : CarbonImmutable::parse($since)->utc();
    }
}
