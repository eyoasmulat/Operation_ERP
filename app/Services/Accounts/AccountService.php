<?php

namespace App\Services\Accounts;

use App\Authorization\LastAdministratorGuard;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Services\Access\RecordsAccessChanges;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Login accounts: invitation flow, deactivation and reactivation.
 *
 * Creating an account is deliberately separate from giving it access: invite()
 * assigns no roles. Access is configured centrally through RoleService /
 * AccessGrantService.
 *
 * No password is ever generated for a human to read: the account starts with a
 * random unusable password and the person chooses their own through a
 * single-use, expiring link.
 */
final class AccountService
{
    use RecordsAccessChanges;

    public function __construct(private readonly LastAdministratorGuard $guard) {}

    /**
     * @param  array{name: string, email: string, employee_profile_id?: int|null}  $data
     */
    public function invite(array $data, ?User $actor = null): User
    {
        return DB::transaction(function () use ($data, $actor): User {
            $profile = null;

            if (! empty($data['employee_profile_id'])) {
                $profile = EmployeeProfile::query()->lockForUpdate()->findOrFail($data['employee_profile_id']);

                if ($profile->user_id !== null) {
                    throw ValidationException::withMessages([
                        'employee_profile_id' => 'This employee already has a login account.',
                    ]);
                }
            }

            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'email' => Str::lower(trim($data['email'])),
                'password' => Str::random(64), // hashed by the model cast; nobody ever sees it
                'invited_at' => now(),
            ])->save();

            $profile?->forceFill(['user_id' => $user->getKey()])->save();

            $this->record('account.invited', $actor, $user, ['employee_profile_id' => $profile?->getKey()]);

            return $user;
        });
    }

    /**
     * Email a fresh single-use link. Returns false if the mail could not be sent
     * (the account still exists; an administrator can resend).
     */
    public function sendInvitation(User $user): bool
    {
        if ($user->accountStatus() !== 'pending') {
            return false;
        }

        try {
            $token = Password::broker('invitations')->createToken($user);
            $user->notify(new AccountInvitation($token));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Complete an invitation. Returns false for any problem (bad or expired
     * token, unknown, deactivated or already-active account) without saying
     * which, so the endpoint cannot be used to probe for accounts.
     */
    public function acceptInvitation(string $email, string $token, string $password): bool
    {
        $user = User::query()->where('email', Str::lower(trim($email)))->first();

        if ($user === null || $user->accountStatus() !== 'pending') {
            return false;
        }

        $status = Password::broker('invitations')->reset(
            ['email' => $user->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'invitation_accepted_at' => now(),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->setRememberToken(Str::random(60));

                $user->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return false;
        }

        $this->record('account.invitation_accepted', null, $user);

        return true;
    }

    /**
     * Block the account everywhere, immediately, but keep every record that
     * points at it (employee profile, comments, approvals, history).
     */
    public function deactivate(User $user, ?User $actor = null): User
    {
        return $this->guard->protect(function () use ($user, $actor): User {
            $user->forceFill([
                'deactivated_at' => now(),
                'deactivated_by' => $actor?->getKey(),
            ])->setRememberToken(Str::random(60));
            $user->save();

            // Kill live sessions (database driver). Other drivers are covered by the
            // EnsureAccountIsActive middleware, which checks on every request.
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
            }

            $this->record('account.deactivated', $actor, $user);

            return $user;
        });
    }

    public function reactivate(User $user, ?User $actor = null): User
    {
        return DB::transaction(function () use ($user, $actor): User {
            $user->forceFill(['deactivated_at' => null, 'deactivated_by' => null])->save();

            $this->record('account.reactivated', $actor, $user);

            return $user;
        });
    }

    /**
     * Credentials for the password-reset broker. Deactivated accounts and accounts still
     * waiting for their invitation are excluded: they get no reset link and cannot reset.
     *
     * @return array<string, mixed>
     */
    public static function resetCredentials(string $email): array
    {
        return [
            'email' => Str::lower(trim($email)),
            'eligible_account' => fn ($query) => $query
                ->whereNull('deactivated_at')
                ->where(fn ($w) => $w->whereNull('invited_at')->orWhereNotNull('invitation_accepted_at')),
        ];
    }

    /**
     * Send a reset link if (and only if) the account is eligible. The caller must show the same
     * message either way so the form cannot be used to find out which emails have accounts.
     */
    public function sendPasswordResetLink(string $email): void
    {
        Password::broker()->sendResetLink(self::resetCredentials($email));
    }

    /**
     * Returns false for every kind of problem (bad or expired token, unknown, deactivated or pending
     * account) without saying which.
     */
    public function resetPassword(string $email, string $token, string $password): bool
    {
        $status = Password::broker()->reset(
            self::resetCredentials($email) + ['token' => $token, 'password' => $password, 'password_confirmation' => $password],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password])->setRememberToken(Str::random(60));
                $user->save();

                // A reset means "someone else may have my password": end every other session.
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
                }

                event(new PasswordReset($user));

                $this->record('account.password_reset', null, $user);
            },
        );

        return $status === Password::PASSWORD_RESET;
    }
}
