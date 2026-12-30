<?php

namespace App\Http\Requests\Scoring;

use App\Http\Requests\Concerns\ReadsMonthInPath;
use Illuminate\Foundation\Http\FormRequest;

class MonthRequest extends FormRequest
{
    use ReadsMonthInPath;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [];
    }
}
