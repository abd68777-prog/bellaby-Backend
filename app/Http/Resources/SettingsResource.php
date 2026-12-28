<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Settings`: the saved ones and the two that follow from them.
 *
 * @property array<string, mixed> $resource
 */
class SettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource,
            'timezone' => config('app.business_timezone'),
            'payment_due_soon_days' => $this->resource['payment_alert_days_before'],
        ];
    }
}
