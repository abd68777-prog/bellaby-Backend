<?php

namespace App\Actions;

use App\Enums\ErrorCode;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class VerifyOtp
{
    /**
     * Uses the code up and returns its representative.
     *
     * @throws ApiException When the code is wrong or no longer works.
     */
    public function handle(string $phone, string $code): User
    {
        // Returned and thrown after the transaction, which would forget the attempt.
        $refusal = DB::transaction(function () use ($phone, $code): ?ApiException {
            $otp = OtpCode::query()->where('phone', $phone)->latest('id')->lockForUpdate()->first();

            if ($otp === null || ! $otp->isUsable()) {
                return new ApiException(ErrorCode::OtpExpired, details: ['attempts_left' => null]);
            }

            if (hash_equals($otp->code_hash, OtpCode::hash($phone, $code))) {
                $otp->update(['used_at' => now()]);

                return null;
            }

            $otp->increment('wrong_attempts');
            $attemptsLeft = OtpCode::MAX_WRONG_ATTEMPTS - $otp->wrong_attempts;

            return $attemptsLeft > 0
                ? new ApiException(ErrorCode::OtpInvalid, details: ['attempts_left' => $attemptsLeft])
                : new ApiException(ErrorCode::OtpAttemptsExceeded, headers: ['Retry-After' => OtpCode::secondsUntilNext($phone)]);
        });

        if ($refusal !== null) {
            throw $refusal;
        }

        return User::query()->where(['phone' => $phone, 'type' => UserType::Rep])->first()
            ?? throw new ApiException(ErrorCode::OtpExpired, details: ['attempts_left' => null]);
    }
}
