<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(config()->integer('app.api_rate_limit'))
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        $this->limitPaginationToTheContract();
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
