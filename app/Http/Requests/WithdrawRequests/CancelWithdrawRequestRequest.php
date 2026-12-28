<?php

namespace App\Http\Requests\WithdrawRequests;

use Illuminate\Foundation\Http\FormRequest;

class CancelWithdrawRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
