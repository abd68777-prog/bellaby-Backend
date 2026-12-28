<?php

namespace App\Http\Controllers\Auth;

use App\Actions\SendOtp;
use App\Actions\SignInRep;
use App\Actions\VerifyOtp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RequestOtpRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Resources\MeResource;
use App\Models\OtpCode;
use Illuminate\Http\JsonResponse;

class RepOtpController extends Controller
{
    public function request(RequestOtpRequest $request, SendOtp $sendOtp): JsonResponse
    {
        $sendOtp->handle($request->validated('phone'));

        return new JsonResponse([
            'resend_after_seconds' => OtpCode::RESEND_AFTER_SECONDS,
            'expires_in_seconds' => OtpCode::LIFETIME_SECONDS,
        ], 202);
    }

    public function verify(VerifyOtpRequest $request, VerifyOtp $verifyOtp, SignInRep $signInRep): JsonResponse
    {
        $user = $verifyOtp->handle($request->validated('phone'), $request->validated('code'));

        $session = $signInRep->handle(
            $user,
            $request->validated('device_id'),
            $request->validated('device_name'),
            $request->validated('app_version'),
        );

        return new JsonResponse([...$session, 'user' => new MeResource($user)]);
    }
}
