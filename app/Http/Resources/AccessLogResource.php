<?php

namespace App\Http\Resources;

use App\Enums\ConfidentialEntity;
use App\Models\AccessLog;
use App\Models\Investigation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One view of a confidential file. Needs `user` loaded for a list.
 *
 * @mixin AccessLog
 */
class AccessLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'user' => new UserRefResource($this->user),
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,
            // A title may tell what the file is about.
            'entity_title' => self::mayOpen($viewer, $this->entity_type) && ! $this->isAboutThem($viewer) ? $this->entity_title : null,
            'viewed_at' => $this->viewed_at->toIso8601ZuluString(),
        ];
    }

    /**
     * Asked once for each kind of file, not for each row: a permission the
     * viewer lacks is looked for in their delegations.
     */
    private static function mayOpen(User $viewer, ConfidentialEntity $kind): bool
    {
        return once(fn (): bool => $viewer->checkPermissionTo($kind->permission()));
    }

    /**
     * Whether it is an investigation of the viewer, who may not know of it.
     */
    private function isAboutThem(User $viewer): bool
    {
        return $this->entity_type === ConfidentialEntity::Investigation && in_array($this->entity_id, self::investigationsOf($viewer), true);
    }

    /**
     * @return list<int>
     */
    private static function investigationsOf(User $viewer): array
    {
        return once(fn (): array => array_values(Investigation::query()->where('subject_user_id', $viewer->id)->pluck('id')->all()));
    }
}
