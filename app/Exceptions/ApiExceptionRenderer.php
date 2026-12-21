<?php

namespace App\Exceptions;

use App\Enums\ErrorCode;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Gives framework exceptions the contract's error shape.
 */
final class ApiExceptionRenderer
{
    public function __invoke(Throwable $exception): ?JsonResponse
    {
        return match (true) {
            $exception instanceof HttpResponseException => null,
            $exception instanceof AuthenticationException => (new ApiException(ErrorCode::Unauthenticated))->render(),
            $exception instanceof ValidationException => (new ApiException(ErrorCode::ValidationFailed, $exception->errors()))->render(),
            $exception instanceof HttpExceptionInterface => $this->renderHttpException($exception),
            default => $this->renderUnexpected($exception),
        };
    }

    private function renderHttpException(HttpExceptionInterface $exception): JsonResponse
    {
        $errorCode = match ($exception->getStatusCode()) {
            401 => ErrorCode::Unauthenticated,
            403 => ErrorCode::Forbidden,
            404 => ErrorCode::NotFound,
            413 => ErrorCode::FileTooLarge,
            426 => ErrorCode::AppUpdateRequired,
            429 => ErrorCode::TooManyRequests,
            default => null,
        };

        if ($errorCode !== null) {
            return (new ApiException($errorCode, headers: $exception->getHeaders()))->render();
        }

        // The contract has no code for these (405, 503, ...).
        $code = $exception->getStatusCode() >= 500 ? 'server_error' : 'bad_request';

        return new JsonResponse(
            ['message' => __('errors.'.$code), 'code' => $code],
            $exception->getStatusCode(),
            $exception->getHeaders(),
        );
    }

    private function renderUnexpected(Throwable $exception): JsonResponse
    {
        $body = ['message' => __('errors.server_error'), 'code' => 'server_error'];

        if (config('app.debug')) {
            $body['debug'] = [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ];
        }

        return new JsonResponse($body, 500);
    }
}
