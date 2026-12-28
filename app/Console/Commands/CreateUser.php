<?php

namespace App\Console\Commands;

use App\Actions\SaveUser;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Makes a web account from the server's shell. Nobody signs up by themselves,
 * so the first one cannot be made through the API.
 */
class CreateUser extends Command
{
    /**
     * @var string
     */
    protected $signature = 'app:create-user
        {email : The email the person signs in to Clerk with}
        {--name= : Shown in the app; the email\'s first part when left out}
        {--role=it : A system role of the web, such as it or logistics}';

    /**
     * @var string
     */
    protected $description = 'Create a web account, such as the first one';

    public function handle(SaveUser $saveUser): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $name = (string) ($this->option('name') ?? Str::before($email, '@'));

        $validator = Validator::make(
            ['email' => $email, 'name' => $name],
            ['email' => ['required', 'email', 'max:255'], 'name' => ['required', 'string', 'max:100']],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        // An agent's account needs an agency, and a representative a phone.
        $roles = array_values(array_filter(
            SystemRole::cases(),
            fn (SystemRole $role): bool => $role->platform() === UserType::Web && $role !== SystemRole::Agent,
        ));
        $role = SystemRole::tryFrom((string) $this->option('role'));

        if (! in_array($role, $roles, true)) {
            $this->error('The role is one of: '.implode(', ', array_column($roles, 'value')));

            return self::FAILURE;
        }

        $roleId = Role::query()->where('name', $role->value)->value('id');

        if ($roleId === null) {
            $this->error('The roles are missing. Run: php artisan db:seed --class=RolesAndPermissionsSeeder');

            return self::FAILURE;
        }

        try {
            $user = $saveUser->handle(new User, ['name' => $name, 'type' => UserType::Web, 'email' => $email, 'role_id' => $roleId]);
        } catch (ApiException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Created account {$user->id}: {$email} ({$role->value}).");

        return self::SUCCESS;
    }
}
