<?php

namespace App\Providers;

use App\Auth\AuthenticateClerkUser;
use App\Auth\ValidateRepToken;
use App\Models\PersonalAccessToken;
use App\Services\Otp\LightOtpSender;
use App\Services\Otp\LogOtpSender;
use App\Services\Otp\OtpSender;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use Laravel\Telescope\TelescopeApplicationServiceProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->app->environment('local') && class_exists(TelescopeApplicationServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }

        $this->app->bind(OtpSender::class, fn (): OtpSender => match (config('services.otp.driver')) {
            'lightotp' => $this->app->make(LightOtpSender::class),
            // It writes sign-in codes in clear text.
            'log' => $this->app->isProduction()
                ? throw new RuntimeException('OTP_DRIVER=log is for development only.')
                : new LogOtpSender,
            default => throw new RuntimeException('Unknown OTP_DRIVER.'),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        $this->configureGuards();

        // hasUser() never authenticates: a public route ignores a bad token.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(config()->integer('app.api_rate_limit'))
            ->by(Auth::hasUser() ? 'user:'.Auth::id() : 'ip:'.$request->ip()));

        // The messages that were received alone: a mistake in the form costs nothing.
        RateLimiter::for('contact', fn (Request $request): Limit => Limit::perHour(5)
            ->by((string) $request->ip())
            ->after(fn (Response $response): bool => $response->isSuccessful()));

        $this->limitPaginationToTheContract();
    }

    /**
     * The `clerk` guard and the device rules of the `rep` guard.
     */
    private function configureGuards(): void
    {
        Auth::viaRequest('clerk', fn (Request $request) => app(AuthenticateClerkUser::class)($request));

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $isValid): bool => app(ValidateRepToken::class)($token, $isValid),
        );
    }

    /**
     * Paginated lists carry only the `meta` fields the contract names.
     */
    private function limitPaginationToTheContract(): void
    {
        ResourceCollection::macro('paginationInformation', fn (Request $request, array $paginated, array $default): array => [
            'meta' => Arr::only($default['meta'], ['current_page', 'last_page', 'per_page', 'total']),
            'links' => $default['links'],
        ]);
    }
}
