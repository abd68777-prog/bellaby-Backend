<?php

namespace App\Services\Otp;

use App\Exceptions\ApiException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Delivers a sign-in code to a phone. The application makes the code and
 * checks it; a sender only carries the message.
 */
interface OtpSender
{
    /**
     * @param  string  $phone  In E.164 format.
     * @param  string  $idempotencyKey  Lets the provider drop a repeated send.
     *
     * @throws ApiException When the provider asks to wait or refuses the number.
     * @throws ServiceUnavailableHttpException When the provider is down or cannot send.
     */
    public function send(string $phone, string $code, string $idempotencyKey): void;
}
