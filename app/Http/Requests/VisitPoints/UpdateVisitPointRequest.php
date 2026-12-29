<?php

namespace App\Http\Requests\VisitPoints;

use App\Enums\ListKey;
use App\Http\Requests\Auth\RequestOtpRequest;
use App\Models\ListEntry;
use App\Models\User;
use App\Models\VisitPoint;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The contract's `VisitPointInput`. The location is never edited.
 */
class UpdateVisitPointRequest extends FormRequest
{
    private ?VisitPoint $point = null;

    public function visitPoint(): VisitPoint
    {
        /** @var User $user */
        $user = $this->user();

        return $this->point ??= VisitPoint::query()->visibleTo($user)->findOrFail((int) $this->route('id'));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        // A point out of reach is a 404 before anything is said about it.
        $point = $this->visitPoint();

        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'type_id' => ['sometimes', 'required', 'integer', $this->entryOf(ListKey::VisitPointTypes, $point->type_id)],
            'specialty_id' => ['nullable', 'integer', $this->entryOf(ListKey::Specialties, $point->specialty_id)],
            'phone' => ['nullable', 'string', 'regex:'.RequestOtpRequest::PHONE_PATTERN],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * An entry in use, or the one the point has already.
     */
    private function entryOf(ListKey $list, ?int $current): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($list, $current): void {
            if ((int) $value !== $current && ListEntry::query()->whereKey($value)->where(['list_key' => $list, 'is_active' => true])->doesntExist()) {
                $fail('validation.exists')->translate();
            }
        };
    }
}
