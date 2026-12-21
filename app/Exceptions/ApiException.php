<?php

namespace App\Exceptions;

use App\Enums\ErrorCode;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * An expected failure with a contract code. Rendered as the contract's Error,
 * or as ValidationErrorBody when the status is 422.
 */
class ApiException extends RuntimeException implements ShouldntReport
{
    /**
     * @param  array<string, list<string>>  $errors  Messages per field, for 422 codes.
     * @param  array<string, mixed>  $details  Extra top-level fields, such as `current_status`.
     * @param  array<string, string|int>  $headers
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        public readonly array $errors = [],
        public readonly array $details = [],
        public readonly array $headers = [],
        ?string $message = null,
        private readonly ?int $status = null,
    ) {
        parent::__construct($message ?? $errorCode->message());
    }

    /**
     * A 422 business rule broken by one field.
     */
    public static function forField(ErrorCode $errorCode, string $field, ?string $message = null): self
    {
        return new self($errorCode, [$field => [$message ?? $errorCode->message()]], message: $message);
    }

    public function render(): JsonResponse
    {
        $status = $this->status ?? $this->errorCode->status();

        $body = [
            ...$this->details,
            'message' => $this->getMessage(),
            'code' => $this->errorCode->value,
        ];

        if ($status === 422) {
            $body['errors'] = (object) $this->errors;
        }

        return new JsonResponse($body, $status, $this->headers);
    }
}
