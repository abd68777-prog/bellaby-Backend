<?php

namespace App\Actions;

use App\Enums\ErrorCode;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Otp\OtpSender;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class SendOtp
{
    public function __construct(private OtpSender $sender) {}

    /**
     * @throws ApiException When the phone is no representative's, or must wait.
     */
    public function handle(string $phone): void
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $otp = $this->store($phone, $code);

        try {
            $this->sender->send($phone, $code, "otp-{$otp->id}");
        } catch (Throwable $exception) {
            // Nothing was sent, so it does not count towards the phone's limit.
            $otp->delete();

            throw $exception;
        }
    }

    private function store(string $phone, string $code): OtpCode
    {
        return DB::transaction(function () use ($phone, $code): OtpCode {
            // The lock makes two requests at once wait for each other.
            $user = User::query()->where(['phone' => $phone, 'type' => UserType::Rep])->lockForUpdate()->first();

            if ($user === null) {
                throw new ApiException(ErrorCode::PhoneNotRegistered);
            }

            $wait = OtpCode::secondsUntilNext($phone);

            if ($wait > 0) {
                throw new ApiException(ErrorCode::TooManyRequests, headers: ['Retry-After' => $wait]);
            }

            return OtpCode::query()->create([
                'phone' => $phone,
                'code_hash' => OtpCode::hash($phone, $code),
                'expires_at' => now()->addSeconds(OtpCode::LIFETIME_SECONDS),
            ]);
        });
    }
}
