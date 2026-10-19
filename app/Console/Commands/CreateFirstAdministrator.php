<?php

namespace App\Console\Commands;

use App\Authorization\DataScope;
use App\Authorization\LastAdministratorGuard;
use App\Authorization\PermissionRegistry;
use App\Authorization\PermissionSynchronizer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateFirstAdministrator extends Command
{
    protected $signature = 'access:create-first-admin
        {--name= : Full name}
        {--email= : Login email}
        {--role= : Name for the initial administrator role (default from config/authorization.php)}';

    protected $description = 'One-time setup: create the first administrator account and its administrator role';

    public function handle(
        PermissionSynchronizer $synchronizer,
        PermissionRegistry $registry,
        LastAdministratorGuard $guard,
    ): int {
        $synchronizer->sync();

        if ($guard->administratorCount() > 0) {
            $this->error('An administrator already exists, so this command will not create another. Use the access management screens instead.');

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask('Full name')));
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('Email'))));

        $identity = Validator::make(
            ['name' => $name, 'email' => $email],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255', 'unique:users,email']],
        );

        if ($identity->fails()) {
            foreach ($identity->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        // Never accepted as an option: arguments end up in shell history and process lists.
        $password = (string) $this->secret('Password');
        $confirmation = (string) $this->secret('Confirm password');

        $passwordCheck = Validator::make(
            ['password' => $password, 'password_confirmation' => $confirmation],
            ['password' => ['required', 'confirmed', Password::min((int) config('authorization.password_min_length', 12))]],
        );

        if ($passwordCheck->fails()) {
            foreach ($passwordCheck->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $roleName = (string) ($this->option('role') ?: config('authorization.initial_administrator_role'));

        DB::transaction(function () use ($name, $email, $password, $roleName, $registry): void {
            $role = Role::query()->firstOrCreate(
                ['name' => $roleName, 'guard_name' => (string) config('auth.defaults.guard', 'web')],
                ['description' => 'Created during initial setup. Fully editable.', 'data_scope' => DataScope::All, 'is_active' => true],
            );

            $role->forceFill(['is_active' => true, 'data_scope' => DataScope::All])->save();
            $role->syncPermissions(...Permission::query()->whereIn('name', $registry->names())->get()->all());

            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => $password, // hashed by the model cast
                'email_verified_at' => now(),
                'invited_at' => now(),
                'invitation_accepted_at' => now(),
            ])->save();

            $user->assignRole($role);
        });

        $this->info("Administrator [{$email}] created with role [{$roleName}]. You can sign in now.");

        return self::SUCCESS;
    }
}
