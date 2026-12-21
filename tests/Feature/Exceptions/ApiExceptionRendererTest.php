<?php

namespace Tests\Feature\Exceptions;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class ApiExceptionRendererTest extends TestCase
{
    use RefreshDatabase;

    private function routeThatThrows(Throwable $exception): string
    {
        Route::middleware('api')->get('/api/v1/error-test', fn () => throw $exception);

        return '/api/v1/error-test';
    }

    public function test_a_signed_out_request_receives_a_401_even_without_an_accept_header(): void
    {
        Route::middleware(['api', 'auth:clerk,rep'])->get('/api/v1/error-test', fn () => 'secret');

        $this->get('/api/v1/error-test')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'انتهت جلستك أو لم تسجّل الدخول.', 'code' => 'unauthenticated']);
    }

    public function test_a_denied_action_receives_a_403(): void
    {
        $this->get($this->routeThatThrows(new AuthorizationException))
            ->assertForbidden()
            ->assertExactJson(['message' => 'لا تملك صلاحية لهذا الإجراء.', 'code' => 'forbidden']);
    }

    public function test_a_missing_record_receives_a_404_that_does_not_name_the_model(): void
    {
        Route::middleware('api')->get('/api/v1/error-test/{id}', fn (int $id) => User::query()->findOrFail($id));

        $this->get('/api/v1/error-test/999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'العنصر المطلوب غير موجود.', 'code' => 'not_found']);
    }

    public function test_an_unknown_path_receives_a_json_404(): void
    {
        $this->get('/')->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_an_unsupported_method_receives_a_405_that_lists_the_allowed_ones(): void
    {
        Route::middleware('api')->get('/api/v1/error-test', fn () => 'ok');

        $this->delete('/api/v1/error-test')
            ->assertMethodNotAllowed()
            ->assertHeader('Allow', 'GET, HEAD')
            ->assertJsonPath('code', 'bad_request');
    }

    public function test_requests_over_the_limit_receive_a_429_with_retry_after(): void
    {
        config(['app.api_rate_limit' => 1]);
        Route::middleware('api')->get('/api/v1/error-test', fn () => 'ok');

        $this->freezeSecond();
        $this->get('/api/v1/error-test')->assertOk();

        $this->get('/api/v1/error-test')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After', '60')
            ->assertExactJson(['message' => 'طلبات كثيرة. انتظر قليلًا ثم حاول مرة أخرى.', 'code' => 'too_many_requests']);
    }

    public function test_a_field_business_rule_receives_a_422_with_the_message_under_the_field(): void
    {
        $exception = ApiException::forField(ErrorCode::InsufficientStock, 'lines.0.quantity', 'المتاح 3 فقط.');

        $this->get($this->routeThatThrows($exception))
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'المتاح 3 فقط.',
                'code' => 'insufficient_stock',
                'errors' => ['lines.0.quantity' => ['المتاح 3 فقط.']],
            ]);
    }

    public function test_a_422_without_fields_still_sends_errors_as_an_object(): void
    {
        $response = $this->get($this->routeThatThrows(new ApiException(ErrorCode::CountHasNoLines)));

        $this->assertStringContainsString('"errors":{}', $response->content());
    }

    public function test_a_conflict_receives_a_409_with_its_details(): void
    {
        $exception = new ApiException(ErrorCode::AlreadyDecided, details: ['current_status' => 'RESTOCKED']);

        $this->get($this->routeThatThrows($exception))
            ->assertConflict()
            ->assertExactJson([
                'message' => 'اتُّخذ قرار سابق بهذا الشأن.',
                'code' => 'already_decided',
                'current_status' => 'RESTOCKED',
            ]);
    }

    public function test_an_unexpected_failure_receives_a_500_that_hides_the_cause(): void
    {
        config(['app.debug' => false]);

        $this->get($this->routeThatThrows(new RuntimeException('SQL password')))
            ->assertInternalServerError()
            ->assertExactJson(['message' => 'حدث خطأ غير متوقع. حاول مرة أخرى.', 'code' => 'server_error']);
    }
}
