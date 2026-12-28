<?php

namespace App\Console\Commands;

use App\Actions\SaveAgent;
use App\Actions\SaveUser;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Http\Requests\Auth\RequestOtpRequest;
use App\Models\Governorate;
use App\Models\Role;
use App\Models\User;
use App\Services\Clerk\ClerkClient;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * One account for each role, to try the screens with. The addresses are
 * Clerk's test ones, which get no email, so this is for development only.
 */
class CreateDemoAccounts extends Command
{
    /**
     * @var string
     */
    protected $signature = 'app:create-demo-accounts
        {--password= : For every web account; a random one when left out}
        {--rep-phone= : Also make a representative who signs in with this number}';

    /**
     * @var string
     */
    protected $description = 'Create a demo account for each role (development only)';

    public function handle(ClerkClient $clerk, SaveUser $saveUser, SaveAgent $saveAgent): int
    {
        $phone = $this->option('rep-phone');
        $roleIds = Role::query()->where('is_system', true)->pluck('id', 'name');

        $problem = match (true) {
            // A test address' code is public: such accounts protect nothing.
            ! $this->laravel->environment('local', 'testing') => 'Demo accounts are made only when APP_ENV is local.',
            ! $clerk->isConfigured() => 'Clerk is not configured: set CLERK_SECRET_KEY.',
            ! $clerk->isTestInstance() => 'CLERK_SECRET_KEY is not a test key (sk_test_).',
            $roleIds->count() < count(SystemRole::cases()) => 'The roles are missing. Run: php artisan db:seed --class=RolesAndPermissionsSeeder',
            $phone !== null && preg_match(RequestOtpRequest::PHONE_PATTERN, $phone) !== 1 => 'The number is written like +9639XXXXXXXX.',
            default => null,
        };

        if ($problem !== null) {
            $this->error($problem);

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?? Str::password(16, symbols: false));
        $rows = [];

        try {
            foreach (SystemRole::cases() as $role) {
                if ($role->platform() !== UserType::Web) {
                    continue;
                }

                $email = "demo.{$role->value}+clerk_test@example.com";

                // Clerk first: the new account then needs no invitation.
                $clerkUserId = $clerk->accountId($email);

                if ($clerkUserId === null) {
                    $clerk->createAccount($email, $password);
                } else {
                    $clerk->setPassword($clerkUserId, $password);
                }

                if (User::query()->where('email', $email)->doesntExist()) {
                    $saveUser->handle(new User, [
                        'name' => $role->label().' (تجريبي)',
                        'type' => UserType::Web,
                        'email' => $email,
                        'role_id' => $roleIds[$role->value],
                        ...$this->scope($role, $saveAgent),
                    ]);
                }

                $rows[] = [$role->label(), $email];
            }

            if ($phone !== null) {
                if (User::query()->where('phone', $phone)->where('type', UserType::Rep)->doesntExist()) {
                    $saveUser->handle(new User, [
                        'name' => SystemRole::Rep->label().' (تجريبي)',
                        'type' => UserType::Rep,
                        'phone' => $phone,
                        'role_id' => $roleIds[SystemRole::Rep->value],
                        ...$this->scope(SystemRole::Rep, $saveAgent),
                    ]);
                }

                $rows[] = [SystemRole::Rep->label(), $phone];
            }
        } catch (ServiceUnavailableHttpException $exception) {
            $this->error($this->clerkReason($exception));

            return self::FAILURE;
        } catch (ApiException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Role', 'Sign in with'], $rows);
        $this->info("Password of the web accounts: {$password}");
        $this->line('If Clerk asks for a code on a new device, try 424242.');

        return self::SUCCESS;
    }

    /**
     * What Clerk said when it refused, such as a password that is too short.
     */
    private function clerkReason(ServiceUnavailableHttpException $exception): string
    {
        $previous = $exception->getPrevious();

        if (! $previous instanceof RequestException) {
            return 'Clerk did not answer. The log says why.';
        }

        $reasons = array_filter(array_map(
            fn (array $error): ?string => $error['long_message'] ?? $error['message'] ?? null,
            $previous->response->json('errors') ?? [],
        ));

        return $reasons === []
            ? "Clerk refused with status {$previous->response->status()}. The log says why."
            : 'Clerk refused: '.implode(' ', $reasons);
    }

    /**
     * What a role needs to see any data: the governorates there are, and for
     * an agent an agency.
     *
     * @return array<string, mixed>
     */
    private function scope(SystemRole $role, SaveAgent $saveAgent): array
    {
        $governorateIds = fn (): array => Governorate::query()->pluck('id')->all();

        return match ($role) {
            SystemRole::Supervisor, SystemRole::Rep => ['governorate_ids' => $governorateIds()],
            SystemRole::Agent => ['agent_id' => $saveAgent->create([
                'name' => 'وكالة تجريبية',
                'contact_name' => 'وكيل تجريبي',
                'phone' => '+963000000000',
                'governorate_ids' => $governorateIds(),
            ])->id],
            default => [],
        };
    }
}
