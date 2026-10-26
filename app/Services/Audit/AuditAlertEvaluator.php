<?php

namespace App\Services\Audit;

use App\Authorization\PermissionRegistry;
use App\Models\Role;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Evaluates the alert rules in config/audit.php 'alerts'. Run every 5 minutes by the scheduler. */
final class AuditAlertEvaluator
{
    public function __construct(
        private readonly AuditAlerter $alerter,
        private readonly PermissionRegistry $permissions,
    ) {}

    /** @return int number of alerts raised */
    public function evaluate(): int
    {
        return $this->failedLogins() + $this->adminRoleChanges() + $this->bulkDeletes() + $this->bulkExports()
            + $this->sealFailures() + $this->writeFailures();
    }

    private function failedLogins(): int
    {
        $rule = (array) config('audit.alerts.failed_logins');
        $window = (int) ($rule['window_minutes'] ?? 10);
        $threshold = (int) ($rule['threshold'] ?? 5);
        $since = now()->subMinutes($window);
        $raised = 0;

        $base = fn () => DB::table('activity_log')->where('event', 'auth.login_failed')->where('created_at', '>=', $since);

        foreach ($base()->whereNotNull('ip_address')->groupBy('ip_address')->havingRaw('count(*) >= ?', [$threshold])
            ->selectRaw('ip_address as k, count(*) as c')->get() as $row) {
            $raised += (int) $this->alerter->raise('failed_logins_ip', (string) $row->k, $window, 'Repeated failed sign-ins from one address',
                "{$row->c} failed sign-ins from {$row->k} in {$window} minutes.", details: ['count' => (int) $row->c]);
        }

        $emailHash = $this->jsonTextPath('attribute_changes', 'attributes', 'email_hash');

        foreach ($base()->selectRaw("{$emailHash} as k, count(*) as c")
            ->groupByRaw($emailHash)->havingRaw('count(*) >= ?', [$threshold])->get() as $row) {
            if ($row->k !== null) {
                $raised += (int) $this->alerter->raise('failed_logins_account', (string) $row->k, $window, 'Repeated failed sign-ins for one account',
                    "{$row->c} failed sign-ins for the same account in {$window} minutes.", details: ['count' => (int) $row->c]);
            }
        }

        return $raised;
    }

    private function adminRoleChanges(): int
    {
        $rule = (array) config('audit.alerts.admin_role_change');

        if (! ($rule['enabled'] ?? true)) {
            return 0;
        }

        $window = (int) ($rule['window_minutes'] ?? 10);
        $critical = $this->permissions->criticalNames();
        $raised = 0;

        $rows = DB::table('activity_log')
            ->whereIn('event', ['role.permissions_changed', 'role.updated', 'role.activated', 'role.deactivated', 'role.deleted'])
            ->where('created_at', '>=', now()->subMinutes($window))->get(['id', 'event', 'subject_id', 'causer_id']);

        foreach ($rows as $row) {
            $role = Role::query()->find($row->subject_id);

            if ($role === null || $critical === [] || count(array_diff($critical, $role->permissions->pluck('name')->all())) > 0) {
                continue;
            }

            $raised += (int) $this->alerter->raise('admin_role_change', (string) $row->id, $window, 'Administrator role changed',
                "{$row->event} on the administrator-level role “{$role->name}”.", critical: true, details: ['role_id' => $role->id, 'entry_id' => $row->id]);
        }

        return $raised;
    }

    private function bulkDeletes(): int
    {
        return $this->perCauser('bulk_deletes', fn ($q) => $q->where('event', 'like', '%.deleted'), 'Many deletions by one person',
            fn (int $count, int $window) => "{$count} records were deleted by one person in {$window} minutes.");
    }

    private function bulkExports(): int
    {
        return $this->perCauser('bulk_exports', fn ($q) => $q->whereIn('event', ['audit.exported', 'report.exported']), 'Many exports by one person',
            fn (int $count, int $window) => "{$count} exports by one person in {$window} minutes.");
    }

    private function perCauser(string $name, callable $filter, string $title, callable $body): int
    {
        $rule = (array) config("audit.alerts.{$name}");
        $window = (int) ($rule['window_minutes'] ?? 5);
        $threshold = (int) ($rule['threshold'] ?? 10);
        $raised = 0;

        $query = DB::table('activity_log')->whereNotNull('causer_id')->where('created_at', '>=', now()->subMinutes($window));
        $filter($query);

        foreach ($query->groupBy('causer_id')->havingRaw('count(*) >= ?', [$threshold])->selectRaw('causer_id as k, count(*) as c')->get() as $row) {
            $raised += (int) $this->alerter->raise($name, (string) $row->k, $window, $title, $body((int) $row->c, $window),
                details: ['count' => (int) $row->c, 'causer_id' => (int) $row->k]);
        }

        return $raised;
    }

    private function sealFailures(): int
    {
        $rule = (array) config('audit.alerts.seal_failure');
        $window = (int) ($rule['window_minutes'] ?? 60);

        if (! ($rule['enabled'] ?? true)) {
            return 0;
        }

        $failed = DB::table('activity_log')->where('event', 'audit.verification_failed')->where('created_at', '>=', now()->subMinutes($window))->latest('id')->first(['id']);

        return $failed === null ? 0 : (int) $this->alerter->raise('seal_failure', (string) $failed->id, $window,
            'Audit log integrity check failed', 'The nightly audit verification found a mismatch. Run audit:verify for details.', critical: true);
    }

    private function writeFailures(): int
    {
        $rule = (array) config('audit.alerts.write_failure');
        $window = (int) ($rule['window_minutes'] ?? 15);
        $at = Cache::get(ActivityLogAuditTrail::WRITE_FAILURE_CACHE_KEY);

        if (! ($rule['enabled'] ?? true) || $at === null || (int) $at < now()->subMinutes($window)->timestamp) {
            return 0;
        }

        return (int) $this->alerter->raise('write_failure', (string) $at, $window, 'Audit log write failure',
            'An audit entry could not be written. See the application log for "Audit log write failed".', critical: true);
    }

    /** JSON text path expression for the current database driver (Postgres production, SQLite tests). */
    private function jsonTextPath(string $column, string ...$keys): string
    {
        if (DB::getDriverName() === 'pgsql') {
            $path = implode('', array_map(fn (string $key) => "->'{$key}'", array_slice($keys, 0, -1)));
            $leaf = end($keys);

            return "{$column}::json{$path}->>'{$leaf}'";
        }

        $path = '$.'.implode('.', $keys);

        return "json_extract({$column}, '{$path}')";
    }
}
