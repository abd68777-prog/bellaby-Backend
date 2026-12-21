<?php

namespace App\Services\Otp;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Sends the code over WhatsApp through LightOTP.
 */
final readonly class LightOtpSender implements OtpSender
{
    private const array PHONE_ERRORS = ['InvalidphoneNumber', 'PhoneNumberCanNotBeEmpty', 'DestinationPhoneNumberIsRequired'];

    public function __construct(
        #[Config('services.lightotp.base_url')] private string $baseUrl,
        #[Config('services.lightotp.key')] private string $apiKey,
        #[Config('services.lightotp.language')] private string $language,
    ) {}

    public function send(string $phone, string $code, string $idempotencyKey): void
    {
        try {
            $response = Http::baseUrl($this->baseUrl)
                ->withHeaders(['X-Api-Key' => $this->apiKey])
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(15)
                ->post('SendMessage', [
                    'otpCode' => $code,
                    'toPhoneE164' => $phone,
                    'languageCode' => $this->language,
                    'idempotencyKey' => $idempotencyKey,
                ]);
        } catch (ConnectionException $exception) {
            Log::error('LightOTP did not answer.', ['error' => $exception->getMessage()]);

            throw new ServiceUnavailableHttpException(previous: $exception);
        }

        if (! $response->successful()) {
            $this->fail($response);
        }
    }

    private function fail(Response $response): never
    {
        $error = (string) $response->json('errorMessage', '');
        $wait = $this->secondsToWait($response, $error);

        // Never the code itself, only why it was refused.
        Log::error('LightOTP refused a message.', ['status' => $response->status(), 'error' => $error]);

        throw match (true) {
            $wait !== null => new ApiException(ErrorCode::TooManyRequests, headers: ['Retry-After' => $wait]),
            in_array($error, self::PHONE_ERRORS, true) => ApiException::forField(
                ErrorCode::ValidationFailed,
                'phone',
                __('validation.regex', ['attribute' => __('validation.attributes.phone')]),
            ),
            default => new ServiceUnavailableHttpException,
        };
    }

    /**
     * LightOTP refuses a repeated send with a sentence that holds the time to
     * wait ("Please wait 00:02:00"), and doubles it on every repeat.
     */
    private function secondsToWait(Response $response, string $error): ?int
    {
        if (preg_match('/wait\s+(\d+):(\d{2}):(\d{2})/i', $error, $wait) === 1) {
            return max(1, (int) $wait[1] * 3600 + (int) $wait[2] * 60 + (int) $wait[3]);
        }

        return $response->status() === 429 ? (int) ($response->header('Retry-After') ?: 60) : null;
    }
}
