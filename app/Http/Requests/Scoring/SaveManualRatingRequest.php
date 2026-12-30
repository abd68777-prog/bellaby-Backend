<?php

namespace App\Http\Requests\Scoring;

use App\Enums\RatingScale;
use App\Http\Requests\Concerns\ReadsMonth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveManualRatingRequest extends FormRequest
{
    use ReadsMonth;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer'],
            'month' => ['required', 'date_format:Y-m'],
            'score' => ['required', Rule::enum(RatingScale::class)],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function score(): RatingScale
    {
        return RatingScale::from((string) $this->validated('score'));
    }
}
