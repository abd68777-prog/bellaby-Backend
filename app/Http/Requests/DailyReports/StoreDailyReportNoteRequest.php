<?php

namespace App\Http\Requests\DailyReports;

use Illuminate\Foundation\Http\FormRequest;

class StoreDailyReportNoteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:2000'],
        ];
    }
}
