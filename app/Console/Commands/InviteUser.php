<?php

namespace App\Console\Commands;

use App\Actions\InviteToClerk;
use App\Enums\ClerkInvitationResult;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Sends an invitation again: one lapses after a month.
 */
class InviteUser extends Command
{
    /**
     * @var string
     */
    protected $signature = 'app:invite-user {email : The email of an account that has not signed in yet}';

    /**
     * @var string
     */
    protected $description = 'Send a web account its Clerk invitation again';

    public function handle(InviteToClerk $invite): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->firstWhere('email', $email);

        if ($user === null) {
            $this->error('No account has this email.');

            return self::FAILURE;
        }

        try {
            $result = $invite->handle($user);
        } catch (ServiceUnavailableHttpException) {
            $this->error('Clerk refused or did not answer. The log says why.');

            return self::FAILURE;
        }

        [$method, $message, $status] = match ($result) {
            ClerkInvitationResult::Sent => ['info', 'The invitation was sent.', self::SUCCESS],
            ClerkInvitationResult::HasClerkAccount => ['info', 'This email has a Clerk account already: the person only has to sign in.', self::SUCCESS],
            ClerkInvitationResult::NotNeeded => ['warn', 'No invitation: the account has signed in before, is closed, or is not a web one.', self::FAILURE],
            ClerkInvitationResult::NotConfigured => ['error', 'Clerk is not configured: set CLERK_SECRET_KEY.', self::FAILURE],
        };

        $this->{$method}($message);

        return $status;
    }
}
