<?php

namespace App\Http\Controllers\PublicWebsite;

use App\Actions\ReceiveSiteMessage;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicWebsite\ContactRequest;
use App\Services\Turnstile\TurnstileVerifier;
use Illuminate\Http\Response;

class ContactController extends Controller
{
    /**
     * @throws ApiException When Turnstile refuses the visitor's token.
     */
    public function __invoke(ContactRequest $request, TurnstileVerifier $turnstile, ReceiveSiteMessage $receiveMessage): Response
    {
        // Last, as a token is good for one check.
        if (! $turnstile->accepts($request->validated('captcha_token'))) {
            throw ApiException::forField(ErrorCode::ValidationFailed, 'captcha_token', __('validation.captcha'));
        }

        $receiveMessage->handle($request->safe()->except('captcha_token'));

        return new Response(status: 201);
    }
}
