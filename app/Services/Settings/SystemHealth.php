<?php

namespace App\Services\Settings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;


class SystemHealth
{
    /**
     * @return array{environment: array<string, string>, checks: list<array{key: string, label: string, status: string, detail: string}>}
     */
    public function report(): array
    {
        $production = app()->environment('production');

        return [
            'environment' => [
                'Environment' => (string) config('app.env'),
                'Laravel' => app()->version(),
                'PHP' => PHP_VERSION,
                'Database' => (string) config('database.default'),
                'Cache' => (string) config('cache.default'),
                'Queue' => (string) config('queue.default'),
                'Mail' => (string) config('mail.default'),
            ],
            'checks' => array_values(array_filter([
                $this->debug($production),
                $this->https($production),
                $this->secureCookies($production),
                $this->privateStorage(),
                $this->mail($production),
                $this->queueDriver($production),
                $this->cacheDriver($production),
                $this->failedJobs(),
                $this->queueBacklog(),
                $this->scheduler(),
            ])),
        ];
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function check(string $key, string $label, string $status, string $detail): array
    {
        return compact('key', 'label', 'status', 'detail');
    }

    private function debug(bool $production): array
    {
        if ((bool) config('app.debug')) {
            return $this->check('debug', 'Debug mode', $production ? 'fail' : 'warn', $production
                ? 'Debug mode is on in production. Error pages can expose code, paths and secrets. Set APP_DEBUG=false.'
                : 'Debug mode is on. Fine for development; it must be off in production.');
        }

        return $this->check('debug', 'Debug mode', 'ok', 'Off.');
    }

    private function https(bool $production): ?array
    {
        $secure = str_starts_with((string) config('app.url'), 'https://');

        if ($secure) {
            return $this->check('https', 'Secure address', 'ok', 'APP_URL uses HTTPS.');
        }

        return $production
            ? $this->check('https', 'Secure address', 'warn', 'APP_URL does not use HTTPS. Sessions and passwords should only travel over HTTPS.')
            : null;
    }

    private function secureCookies(bool $production): ?array
    {
        if (! $production) {
            return null;
        }

        return config('session.secure') === true
            ? $this->check('cookies', 'Secure session cookies', 'ok', 'Cookies are only sent over HTTPS.')
            : $this->check('cookies', 'Secure session cookies', 'warn', 'Set SESSION_SECURE_COOKIE=true so session cookies are never sent over plain HTTP.');
    }

    private function privateStorage(): array
    {
        return config('filesystems.default') === 'public'
            ? $this->check('storage', 'File storage', 'fail', 'The default disk is public. Uploaded documents would be reachable without signing in.')
            : $this->check('storage', 'File storage', 'ok', 'Files are stored on a private disk and served only after an authorization check.');
    }

    private function mail(bool $production): array
    {
        $mailer = (string) config('mail.default');

        if (in_array($mailer, ['log', 'array'], true)) {
            return $this->check('mail', 'Email delivery', $production ? 'warn' : 'info', "Mail is set to \"{$mailer}\": messages are not delivered. Configure a real mail service before go-live.");
        }

        return $this->check('mail', 'Email delivery', 'ok', "Mail is sent through \"{$mailer}\".");
    }

    private function queueDriver(bool $production): ?array
    {
        if (config('queue.default') === 'sync') {
            return $this->check('queue', 'Background jobs', $production ? 'warn' : 'info', 'Jobs run inside the web request (sync). Use a queue worker in production so slow work never blocks users.');
        }

        return null;
    }

    private function cacheDriver(bool $production): ?array
    {
        return $production && config('cache.default') === 'array'
            ? $this->check('cache', 'Cache', 'warn', 'The array cache forgets everything between requests. Use Redis or the database cache.')
            : null;
    }

    private function failedJobs(): ?array
    {
        try {
            if (! Schema::hasTable('failed_jobs')) {
                return null;
            }

            $count = DB::table('failed_jobs')->count();
        } catch (Throwable) {
            return null;
        }

        return $count > 0
            ? $this->check('failed_jobs', 'Failed jobs', 'warn', "{$count} background job(s) have failed. Inspect them with php artisan queue:failed and retry with php artisan queue:retry all.")
            : $this->check('failed_jobs', 'Failed jobs', 'ok', 'No failed jobs.');
    }

    private function queueBacklog(): ?array
    {
        if (config('queue.default') !== 'database') {
            return null;
        }

        try {
            if (! Schema::hasTable('jobs')) {
                return null;
            }

            $oldest = DB::table('jobs')->whereNull('reserved_at')->min('available_at');
        } catch (Throwable) {
            return null;
        }

        if ($oldest === null) {
            return $this->check('queue_backlog', 'Queue worker', 'ok', 'No jobs are waiting.');
        }

        $waitingMinutes = (int) floor((now()->timestamp - (int) $oldest) / 60);

        return $waitingMinutes >= 10
            ? $this->check('queue_backlog', 'Queue worker', 'warn', "The oldest job has been waiting {$waitingMinutes} minutes. A queue worker may not be running (php artisan queue:work).")
            : $this->check('queue_backlog', 'Queue worker', 'ok', 'Jobs are being picked up.');
    }

    private function scheduler(): array
    {
        try {
            $last = Cache::get('system.scheduler_heartbeat');
        } catch (Throwable) {
            $last = null;
        }

        if ($last === null) {
            return $this->check('scheduler', 'Scheduler', 'warn', 'No scheduler heartbeat yet. Reminders and escalations only run if cron calls "php artisan schedule:run" every minute.');
        }

        $minutes = (int) floor((now()->timestamp - (int) $last) / 60);

        return $minutes > 5
            ? $this->check('scheduler', 'Scheduler', 'warn', "The scheduler last ran {$minutes} minutes ago. Reminders and escalations are not being sent. Check the cron entry.")
            : $this->check('scheduler', 'Scheduler', 'ok', 'Running.');
    }
}
