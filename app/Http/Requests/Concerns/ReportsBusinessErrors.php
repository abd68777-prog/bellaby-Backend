<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Contracts\Validation\Validator;

/**
 * For a form request that returns every broken rule at once, those of the
 * fields' shape and the business ones together, under one code.
 */
trait ReportsBusinessErrors
{
    /**
     * @var list<ErrorCode> The business rules broken, one per message added.
     */
    private array $broken = [];

    /**
     * The business codes of the request. The first one broken names the
     * response, so the last is named only when nothing else is wrong.
     *
     * @return non-empty-list<ErrorCode>
     */
    abstract protected function businessCodes(): array;

    protected function failedValidation(Validator $validator): void
    {
        $errors = $validator->errors();

        throw new ApiException($this->errorCodeFor($errors->count()), $errors->toArray());
    }

    private function break(Validator $validator, string $field, ErrorCode $errorCode, ?string $message = null): void
    {
        $validator->errors()->add($field, $message ?? $errorCode->message());
        $this->broken[] = $errorCode;
    }

    /**
     * A plain mistake comes first.
     */
    private function errorCodeFor(int $messages): ErrorCode
    {
        if ($messages > count($this->broken)) {
            return ErrorCode::ValidationFailed;
        }

        foreach ($this->businessCodes() as $errorCode) {
            if (in_array($errorCode, $this->broken, true)) {
                return $errorCode;
            }
        }

        return ErrorCode::ValidationFailed;
    }
}
