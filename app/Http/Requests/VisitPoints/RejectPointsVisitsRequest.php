<?php

namespace App\Http\Requests\VisitPoints;

use App\Models\User;
use App\Models\VisitPoint;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One reason for the visits of several points.
 */
class RejectPointsVisitsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'visit_point_ids' => ['required', 'array', 'list', 'max:100'],
            'visit_point_ids.*' => ['integer', 'distinct'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [$this->check(...)];
    }

    /**
     * @return list<int>
     */
    public function pointIds(): array
    {
        /** @var array<int, int|string> $ids */
        $ids = $this->validated('visit_point_ids');

        return array_values(array_map(intval(...), $ids));
    }

    private function check(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        /** @var User $user */
        $user = $this->user();
        $ids = (array) $this->input('visit_point_ids');
        $known = VisitPoint::query()->visibleTo($user)->whereKey($ids)->pluck('id')->all();

        foreach ($ids as $index => $id) {
            if (! in_array((int) $id, $known, true)) {
                $validator->errors()->add("visit_point_ids.{$index}", __('validation.exists', ['attribute' => __('validation.attributes.visit_point_id')]));
            }
        }
    }
}
