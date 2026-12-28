<?php

namespace Tests\Feature\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Spectator\Exceptions\ResponseValidationException;
use Spectator\Validation\ResponseValidator;
use Tests\Support\StrictContract;
use Tests\TestCase;

class StrictContractTest extends TestCase
{
    private const array PAGE = [
        'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 1],
        'links' => ['first' => null, 'last' => null, 'prev' => null, 'next' => null],
    ];

    private const array BLOCK = [
        'id' => 1, 'type' => 'EMAIL', 'value' => 'a@example.com', 'reason' => 'x',
        'created_by' => ['id' => 1, 'name' => 'x'], 'created_at' => '2026-12-28T08:00:00Z',
        'lifted_at' => null, 'lift_reason' => null, 'lifted_by' => null,
    ];

    /**
     * @param  array<string, mixed>  $body
     * @param  list<string>  $optionalFields
     */
    private function fits(string $operation, int $status, array $body, array $optionalFields = []): bool
    {
        try {
            ResponseValidator::validate(new JsonResponse($body, $status), StrictContract::operation($operation, $status, $optionalFields));
        } catch (ResponseValidationException) {
            return false;
        }

        return true;
    }

    public function test_a_complete_page_matches_and_a_nullable_object_may_be_null(): void
    {
        $lifted = [...self::BLOCK, 'lifted_by' => ['id' => 2, 'name' => 'y']];

        $this->assertTrue($this->fits('GET /blocks', 200, ['data' => [self::BLOCK, $lifted], ...self::PAGE]));
        $this->assertTrue($this->fits('GET /blocks', 200, ['data' => [], ...self::PAGE]));
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function wrongValues(): array
    {
        return [
            'an unknown field' => ['data.0.extra', 1],
            'an unknown field in a nested object' => ['data.0.created_by.email', 'a@example.com'],
            'an unknown field beside the page' => ['extra', 1],
            'a wrong type' => ['data.0.id', '1'],
            'a value outside the enum' => ['data.0.type', 'email'],
            'null where it is not allowed' => ['data.0.created_by', null],
            'a wrong date' => ['data.0.created_at', '28/12/2026'],
        ];
    }

    #[DataProvider('wrongValues')]
    public function test_a_wrong_value_is_refused(string $path, mixed $value): void
    {
        $body = ['data' => [self::BLOCK], ...self::PAGE];
        Arr::set($body, $path, $value);

        $this->assertFalse($this->fits('GET /blocks', 200, $body));
    }

    /**
     * @return list<array{string}>
     */
    public static function documentedFields(): array
    {
        return [['data'], ['meta'], ['meta.total'], ['data.0.reason'], ['data.0.lifted_by'], ['data.0.created_by.name']];
    }

    #[DataProvider('documentedFields')]
    public function test_a_missing_field_is_refused(string $path): void
    {
        $body = ['data' => [self::BLOCK], ...self::PAGE];
        Arr::forget($body, $path);

        $this->assertFalse($this->fits('GET /blocks', 200, $body));
    }

    public function test_only_the_named_field_may_be_left_out(): void
    {
        $body = ['data' => [Arr::except(self::BLOCK, 'reason')], ...self::PAGE];
        $withoutTwo = ['data' => [Arr::except(self::BLOCK, ['reason', 'value'])], ...self::PAGE];

        $this->assertTrue($this->fits('GET /blocks', 200, $body, ['data.*.reason']));
        $this->assertFalse($this->fits('GET /blocks', 200, $withoutTwo, ['data.*.reason']));
        $this->assertFalse($this->fits('GET /blocks', 200, $body), 'The exception outlived its response.');
    }

    public function test_a_409_matches_one_of_its_two_shapes(): void
    {
        $operation = 'POST /stock-counts/{}/approve';
        $status = ['message' => 'x', 'code' => 'invalid_status', 'current_status' => 'DRAFT', 'changed_by' => null, 'changed_at' => null];
        $decided = [
            'message' => 'x', 'code' => 'already_decided', 'current_status' => 'APPROVED', 'decided_by' => ['id' => 1, 'name' => 'x'],
            'decided_at' => '2026-12-28T08:00:00Z', 'reason' => null, 'on_behalf_of' => null,
        ];

        $this->assertTrue($this->fits($operation, 409, $status));
        $this->assertTrue($this->fits($operation, 409, $decided));
        $this->assertFalse($this->fits($operation, 409, ['message' => 'x', 'code' => 'invalid_status']));
    }

    public function test_a_422_keeps_its_free_field_names(): void
    {
        $body = ['message' => 'x', 'code' => 'validation_failed', 'errors' => ['lines.0.quantity' => ['x']]];

        $this->assertTrue($this->fits('POST /blocks', 422, $body));
        $this->assertFalse($this->fits('POST /blocks', 422, Arr::except($body, 'errors')));
        $this->assertFalse($this->fits('POST /blocks', 422, [...$body, 'errors' => ['value' => 'x']]));
    }

    public function test_a_status_must_be_in_the_contract_unless_every_route_may_give_it(): void
    {
        $this->assertTrue($this->fits('GET /blocks', 429, ['message' => 'x', 'code' => 'too_many_requests']));
        $this->assertTrue($this->fits('GET /blocks', 503, ['message' => 'x', 'code' => 'server_error']));
        $this->assertFalse($this->fits('GET /blocks', 429, ['message' => 'x']));
        $this->assertFalse($this->fits('GET /blocks', 418, ['message' => 'x', 'code' => 'not_found']));
    }

    public function test_every_response_of_the_contract_can_be_checked(): void
    {
        $checked = 0;

        foreach (StrictContract::operationNames() as $name) {
            foreach ([200, 201, 202, 204, 401, 403, 404, 409, 413, 422, 426, 429] as $status) {
                $operation = StrictContract::operation($name, $status);

                $this->assertSame([], $operation->getErrors(), "{$name} {$status}");
                $checked += count($operation->responses ?? []);
            }
        }

        $this->assertGreaterThan(1000, $checked);
    }
}
