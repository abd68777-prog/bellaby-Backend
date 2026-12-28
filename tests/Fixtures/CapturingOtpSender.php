<?php

namespace Tests\Fixtures;

use App\Services\Otp\OtpSender;
use Throwable;

/**
 * Keeps the codes instead of sending them.
 */
final class CapturingOtpSender implements OtpSender
{
    /** @var list<array{phone: string, code: string}> */
    public array $sent = [];

    public ?Throwable $failure = null;

    public function send(string $phone, string $code, string $idempotencyKey): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->sent[] = ['phone' => $phone, 'code' => $code];
    }

    public function lastCode(): string
    {
        return $this->sent[array_key_last($this->sent)]['code'];
    }
}
