<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Log;

/**
 * Writes the code to the log instead of sending it, for development and tests.
 */
final class LogOtpSender implements OtpSender
{
    public function send(string $phone, string $code, string $idempotencyKey): void
    {
        Log::info('Sign-in code (not sent).', ['phone' => $phone, 'code' => $code]);
    }
}
