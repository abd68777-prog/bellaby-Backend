<?php

namespace Tests\Concerns;

use App\Http\Controllers\NotImplementedController;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Spectator\Exceptions\ResponseValidationException;
use Spectator\Validation\ResponseValidator;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ContractCoverage;
use Tests\Support\StrictContract;

/**
 * Compares every response a test gets from a route of the contract with
 * docs/openapi.yml. A test needs no call for it.
 */
trait ChecksContract
{
    private bool $checksContract = true;

    /** @var list<string> */
    private array $optionalContractFields = [];

    /**
     * Lets the test's responses leave out fields that the contract describes as
     * conditional, such as `data.contract` or `data.*.location_id`.
     */
    protected function withoutContractFields(string ...$fields): static
    {
        $this->optionalContractFields = array_values($fields);

        return $this;
    }

    /**
     * Turns the comparison off for the rest of the test.
     */
    protected function withoutContractCheck(): static
    {
        $this->checksContract = false;

        return $this;
    }

    protected function checkContract(Request $request, Response $response): void
    {
        $route = $request->route();

        if (! $this->checksContract || ! $route instanceof Route || ! Str::startsWith($route->uri(), 'api/v1/')) {
            return;
        }

        $name = StrictContract::operationName($request->method(), Str::after($route->uri(), 'api/v1'));
        $isUnbuilt = $response->getStatusCode() === 501 && $route->getControllerClass() === NotImplementedController::class;

        // RouteContractTest sees to it that only the tests' own routes are missing.
        if ($isUnbuilt || ! in_array($name, StrictContract::operationNames(), true)) {
            return;
        }

        try {
            ResponseValidator::validate($response, StrictContract::operation($name, $response->getStatusCode(), $this->optionalContractFields));
        } catch (ResponseValidationException $exception) {
            Assert::fail("{$name} answered {$response->getStatusCode()} against the contract.\n{$this->contractViolation($exception)}");
        }

        // A closure is a test's stand-in for the real operation.
        if ($response->isSuccessful() && $route->getControllerClass() !== null) {
            ContractCoverage::ofTheTestRun()->record($name);
        }
    }

    /**
     * The path to the wrong field and what is wrong with it, without the colored
     * print of the whole schema that Spectator adds.
     */
    private function contractViolation(ResponseValidationException $exception): string
    {
        return implode("\n", $exception->getErrors()) ?: $exception->getMessage();
    }
}
