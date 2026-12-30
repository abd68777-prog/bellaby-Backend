<?php

namespace Tests\Feature\Routing;

use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * Compares the registered routes with the contract's `paths`.
 */
class RouteContractTest extends TestCase
{
    private const array GUARDS = ['clerkAuth' => 'clerk', 'repAuth' => 'rep'];

    private const array METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    public function test_every_operation_has_a_route_with_the_contracts_protection_and_no_route_is_extra(): void
    {
        $expected = $this->contractOperations();

        $this->assertCount(256, $expected);
        $this->assertCount(245, array_filter($expected, fn (array $operation): bool => $operation['guards'] !== null));
        $this->assertSame($expected, $this->registeredOperations());
    }

    public function test_no_route_is_hidden_behind_another_one(): void
    {
        foreach (array_keys($this->contractOperations()) as $operation) {
            [$method, $path] = explode(' ', $operation);

            // A month in the path is written as one.
            $url = str_replace('{}', '1', preg_replace('~^(/month-\w+|/budgets|/expenses|/plans/\{})/\{}~', '$1/2027-01', $path));
            $route = Route::getRoutes()->match(Request::create("/api/v1{$url}", $method));

            $this->assertSame($path, $this->pathOf($route), $operation);
        }
    }

    /**
     * @return array<string, array{guards: ?string, permissions: ?string, idempotent: bool}>
     */
    private function contractOperations(): array
    {
        $contract = Yaml::parseFile(base_path('docs/openapi.yml'));
        $operations = [];

        foreach ($contract['paths'] as $path => $item) {
            foreach (array_intersect_key($item, array_flip(self::METHODS)) as $method => $operation) {
                $schemes = array_merge(...array_map(array_keys(...), $operation['security'] ?? $contract['security']));
                $guards = array_map(fn (string $scheme): string => self::GUARDS[$scheme], $schemes);

                $operations[Str::upper($method).' '.$this->withoutParameterNames($path)] = [
                    'guards' => implode(',', $guards) ?: null,
                    'permissions' => implode(',', $operation['x-permissions'] ?? []) ?: null,
                    'idempotent' => in_array(['$ref' => '#/components/parameters/IdempotencyKey'], $operation['parameters'] ?? [], true),
                ];
            }
        }

        ksort($operations);

        return $operations;
    }

    /**
     * @return array<string, array{guards: ?string, permissions: ?string, idempotent: bool}>
     */
    private function registeredOperations(): array
    {
        $operations = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! Str::startsWith($route->uri(), 'api/v1/')) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $argumentsOf = function (string $name) use ($middleware): ?string {
                $matching = array_filter($middleware, fn (string $entry): bool => Str::startsWith($entry, $name.':'));

                return $matching === [] ? null : implode(' + ', array_map(fn (string $entry): string => Str::after($entry, ':'), $matching));
            };

            $operations[$route->methods()[0].' '.$this->pathOf($route)] = [
                'guards' => $argumentsOf('auth'),
                'permissions' => $argumentsOf('permission'),
                'idempotent' => in_array('idempotent', $middleware, true),
            ];
        }

        ksort($operations);

        return $operations;
    }

    private function pathOf(LaravelRoute $route): string
    {
        return $this->withoutParameterNames(Str::after($route->uri(), 'api/v1'));
    }

    /**
     * `/users/{id}` and `/users/{user}` are the same path.
     */
    private function withoutParameterNames(string $path): string
    {
        return (string) preg_replace('/\{[^}]+}/', '{}', $path);
    }
}
