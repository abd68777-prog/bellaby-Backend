<?php

namespace App\Http\Requests\Dashboards;

use App\Http\Requests\Concerns\ReadsMonth;
use Illuminate\Foundation\Http\FormRequest;

class ExecutiveDashboardRequest extends FormRequest
{
    use ReadsMonth;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['month' => ['required', 'date_format:Y-m']];
    }
}
