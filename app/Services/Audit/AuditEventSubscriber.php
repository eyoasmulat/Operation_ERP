<?php

namespace App\Services\Audit;

use App\Events\AccessChanged;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Str;

final class AuditEventSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [
            Login::class => 'onLogin',
            Logout::class => 'onLogout',
            Failed::class => 'onFailedLogin',
            Lockout::class => 'onLockout',
            PasswordReset::class => 'onPasswordReset',
            Verified::class => 'onVerified',
            AccessChanged::class => 'onAccessChanged',
            JobProcessing::class => 'onJobProcessing',
            JobProcessed::class => 'onJobFinished',
            JobExceptionOccurred::class => 'onJobFinished',
            JobFailed::class => 'onJobFailed',
            ScheduledTaskFailed::class => 'onScheduledTaskFailed',
        ];
    }

    /** Stable keyed hash of an attempted email: lets alerts group attempts without storing the address. */
    public static function hashEmail(?string $email): string
    {
        return hash_hmac('sha256', Str::lower(trim((string) $email)), (string) config('app.key'));
    }

    public function onLogin(Login $event): void
    {
        $this->authentication('auth.login', $event->guard, $event->user);
    }

    public function onLogout(Logout $event): void
    {
        $this->authentication('auth.logout', $event->guard, $event->user);
    }

    /** Never stores the password or the typed email, only a hash of the email. */
    public function onFailedLogin(Failed $event): void
    {
        if ($event->guard !== 'web') {
            return;
        }

        app(ActivityLogAuditTrail::class)->write(
            action: 'auth.login_failed',
            subjectType: null,
            subjectId: null,
            after: [
                'email_hash' => self::hashEmail($event->credentials['email'] ?? null),
                'known_account' => $event->user !== null,
            ],
            actor: null,
            failClosed: false,
            outcome: 'failed',
        );
    }

    public function onLockout(Lockout $event): void
    {
        app(ActivityLogAuditTrail::class)->write(
            action: 'auth.lockout',
            subjectType: null,
            subjectId: null,
            after: ['email_hash' => self::hashEmail((string) $event->request->input('email'))],
            actor: null,
            failClosed: false,
            outcome: 'denied',
        );
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            $this->authentication('auth.password_reset_completed', 'web', $event->user);
        }
    }

    public function onVerified(Verified $event): void
    {
        if ($event->user instanceof User) {
            $this->authentication('auth.email_verified', 'web', $event->user);
        }
    }

    public function onAccessChanged(AccessChanged $event): void
    {
        $actor = $event->actorId === null ? null : User::query()->find($event->actorId);
        $reason = $event->details['reason'] ?? null;

        app(ActivityLogAuditTrail::class)->write(
            action: $event->action,
            subjectType: $event->subjectType,
            subjectId: $event->subjectId,
            after: $event->details === [] ? null : $event->details,
            reason: is_string($reason) ? $reason : null,
            actor: $actor,
            failClosed: false,
        );
    }

    public function onJobProcessing(JobProcessing $event): void
    {
        $payload = $event->job->payload();

        app(AuditContext::class)->enterQueue(is_string($payload['audit_request_id'] ?? null) ? $payload['audit_request_id'] : null);
    }

    public function onJobFinished(JobProcessed|JobExceptionOccurred $event): void
    {
        app(AuditContext::class)->leaveQueue();
    }

    public function onJobFailed(JobFailed $event): void
    {
        app(ActivityLogAuditTrail::class)->write(
            action: 'platform.job_failed',
            subjectType: null,
            subjectId: null,
            after: [
                'job' => $event->job->resolveName(),
                'queue' => $event->job->getQueue(),
                'connection' => $event->connectionName,
                'error' => Str::limit($event->exception->getMessage(), 300),
            ],
            actor: null,
            failClosed: false,
            outcome: 'failed',
        );
    }

    public function onScheduledTaskFailed(ScheduledTaskFailed $event): void
    {
        app(ActivityLogAuditTrail::class)->write(
            action: 'platform.scheduler_failed',
            subjectType: null,
            subjectId: null,
            after: [
                'task' => $event->task->description ?: $event->task->command,
                'error' => Str::limit($event->exception->getMessage(), 300),
            ],
            actor: null,
            failClosed: false,
            outcome: 'failed',
        );
    }

    private function authentication(string $action, string $guard, mixed $user): void
    {
        if ($guard !== 'web' || ! $user instanceof User) {
            return;
        }

        app(ActivityLogAuditTrail::class)->write(
            action: $action,
            subjectType: $user->getMorphClass(),
            subjectId: $user->getKey(),
            actor: $user,
            failClosed: false,
        );
    }
}
