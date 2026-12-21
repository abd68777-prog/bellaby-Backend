<?php

namespace Tests\Feature\Services\Otp;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Services\Otp\LightOtpSender;
use App\Services\Otp\LogOtpSender;
use App\Services\Otp\OtpSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Tests\TestCase;

class OtpSenderTest extends TestCase
{
    private function useLightOtp(): OtpSender
    {
        config(['services.otp.driver' => 'lightotp', 'services.lightotp.key' => 'test-key']);

        return app(OtpSender::class);
    }

    public function test_light_otp_gets_the_code_the_phone_and_the_key(): void
    {
        Http::fake(['api.lightotp.com/SendMessage' => Http::response([])]);

        $sender = $this->useLightOtp();
        $sender->send('+963944000000', '482913', 'request-1');

        $this->assertInstanceOf(LightOtpSender::class, $sender);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Api-Key', 'test-key') && $request->data() === [
            'otpCode' => '482913',
            'toPhoneE164' => '+963944000000',
            'languageCode' => 'ar',
            'idempotencyKey' => 'request-1',
        ]);
    }

    public function test_a_request_to_wait_becomes_429_with_the_time_to_wait(): void
    {
        Http::fakeSequence()
            ->push(['errorMessage' => 'Please wait 00:02:00 and try again.'], 400)
            ->push([], 429, ['Retry-After' => '45']);
        $sender = $this->useLightOtp();

        foreach ([120, 45] as $seconds) {
            try {
                $sender->send('+963944000000', '482913', 'request-1');
                $this->fail('The send was accepted.');
            } catch (ApiException $exception) {
                $this->assertSame(ErrorCode::TooManyRequests, $exception->errorCode);
                $this->assertSame(['Retry-After' => $seconds], $exception->headers);
            }
        }
    }

    public function test_a_refused_number_becomes_a_validation_error_of_the_phone(): void
    {
        Http::fake(['*' => Http::response(['errorMessage' => 'InvalidphoneNumber'], 400)]);

        try {
            $this->useLightOtp()->send('+963944000000', '482913', 'request-1');
            $this->fail('The send was accepted.');
        } catch (ApiException $exception) {
            $this->assertSame(ErrorCode::ValidationFailed, $exception->errorCode);
            $this->assertSame(['phone' => ['صيغة رقم الهاتف غير صحيحة.']], $exception->errors);
        }
    }

    public function test_an_outage_becomes_503_and_the_log_has_no_code(): void
    {
        $log = Log::spy();
        Http::fakeSequence()->push(['errorMessage' => 'NoCredit'], 402)->pushFailedConnection('timeout');
        $sender = $this->useLightOtp();
        $refusals = 0;

        for ($i = 0; $i < 2; $i++) {
            try {
                $sender->send('+963944000000', '482913', 'request-1');
            } catch (ServiceUnavailableHttpException) {
                $refusals++;
            }
        }

        $this->assertSame(2, $refusals);
        $log->shouldHaveReceived('error')->twice()
            ->withArgs(fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), '482913'));
    }

    public function test_the_log_driver_writes_the_code_and_sends_nothing(): void
    {
        $log = Log::spy();

        $sender = app(OtpSender::class);
        $sender->send('+963944000000', '482913', 'request-1');

        $this->assertInstanceOf(LogOtpSender::class, $sender);
        $log->shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $context['code'] === '482913');
        Http::assertNothingSent();
    }

    public function test_the_log_driver_is_refused_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->expectException(RuntimeException::class);

        app(OtpSender::class);
    }
}
