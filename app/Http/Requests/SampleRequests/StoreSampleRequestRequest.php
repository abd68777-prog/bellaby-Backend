<?php

namespace App\Http\Requests\SampleRequests;

use App\Enums\ErrorCode;
use App\Enums\LocationType;
use App\Enums\UserType;
use App\Http\Requests\Concerns\ReportsBusinessErrors;
use App\Models\Item;
use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreSampleRequestRequest extends FormRequest
{
    use ReportsBusinessErrors;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'rep_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'list', 'min:1'],
            'lines.*' => ['array'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [$this->check(...)];
    }

    protected function businessCodes(): array
    {
        return [ErrorCode::ItemTypeNotAllowedHere];
    }

    private function check(Validator $validator): void
    {
        // A representative the requester sees, whose account is open.
        if (! $validator->errors()->has('rep_id') && ! Location::query()
            ->visibleTo($this->user())
            ->where('type', LocationType::Rep)
            ->where('is_active', true)
            ->where('user_id', (int) $this->input('rep_id'))
            ->whereRelation('user', fn ($user) => $user->where('type', UserType::Rep)->whereNull('deactivated_at'))
            ->exists()) {
            $this->unknown($validator, 'rep_id', 'rep_id');
        }

        $lines = $this->input('lines');

        if (! is_array($lines) || ! array_is_list($lines)) {
            return;
        }

        $items = Item::query()->findMany(array_filter(array_column(array_filter($lines, 'is_array'), 'item_id'), 'is_numeric'))->keyBy('id');
        $seen = [];

        foreach ($lines as $index => $line) {
            $field = "lines.{$index}.item_id";

            if (! is_array($line) || $validator->errors()->has($field)) {
                continue;
            }

            $item = $items->get((int) $line['item_id']);

            if ($item === null) {
                $this->unknown($validator, $field, 'item_id');
            } elseif (isset($seen[$item->id])) {
                $validator->errors()->add($field, __('validation.duplicate_item_line'));
            } elseif (! $item->is_active) {
                $validator->errors()->add($field, ErrorCode::ItemInactive->message());
            } elseif (! LocationType::Rep->holds($item->type)) {
                $this->break($validator, $field, ErrorCode::ItemTypeNotAllowedHere);
            }

            if ($item !== null) {
                $seen[$item->id] = true;
            }
        }
    }

    private function unknown(Validator $validator, string $field, string $attribute): void
    {
        $validator->errors()->add($field, __('validation.exists', ['attribute' => __("validation.attributes.{$attribute}")]));
    }
}
