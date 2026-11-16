# Deployment

Standard Laravel deploy steps aside (build assets, `migrate --force`,
caches), two background processes must run on the production server. Both
are invisible when missing — no errors, the features simply never fire.

> **Note on Laravel Cloud**: If deploying to [Laravel Cloud](https://cloud.laravel.com/),
> background queue workers and scheduled commands are managed natively via Cloud
> environment settings and runtime workers rather than host-level systemd,
> supervisor, or crontab processes.

## 1. Scheduler — background tasks

`routes/console.php` registers the whole schedule — eight tasks across six
cadences. Nothing in PHP runs those declarations by itself — the server's
cron must call Laravel:

```cron
* * * * * cd /path/to/Operation_ERP && php artisan schedule:run >> /dev/null 2>&1
```

Add with `crontab -e` as the user that owns the app. The line is
every-minute because the fastest tasks need it; slower tasks simply ignore
the extra ticks.

Rather than typing that by hand, `deploy/queue-worker/install-worker.sh`
installs this line **and** the section 2 worker in one command, picking
systemd, systemd user, supervisor or cron as the host supports. It also
refuses to add a second scheduler if one is already in the crontab, so
running it on a machine set up by hand above is safe.

| Task | Cadence | What it does |
| --- | --- | --- |
| `audit:evaluate-alerts` | every 5 minutes | Evaluates system audit logs against security rules (e.g., failed logins, suspicious access, privilege changes). |
| `tickets:check-sla` | every 15 minutes | Checks response and resolution SLAs across open support tickets, flagging breaches and alerting assignees. |
| `notifications:dispatch-reminders` | every 15 minutes | Processes scheduled user reminders and notification alerts due for delivery. |
| `crm:dispatch-follow-ups` | hourly | Evaluates pending CRM follow-ups and due reminders across leads, opportunities, and customers. |
| `workflow:process-escalations` | hourly | Evaluates stale approval steps and escalates stuck workflow tasks to backup approvers or managers. |
| `tasks:generate-recurring` | daily at 01:00 | Spawns new task instances for recurring tasks due on the current day, ready before the business day starts. |
| `crm:dispatch-checklist-reminders` | daily at 07:00 | Scans onboarding and opportunity checklists, dispatching morning reminders for items due today or overdue. |
| `exports:prune --hours=24` | daily at 00:00 | Prunes temporary CSV and Excel export files older than 24 hours to reclaim disk space. |

Every task runs `withoutOverlapping()` and `onOneServer()` against the
configured cache store (`cache_locks` table), so multi-server deployments
sharing the database cache still run each task only once.

Failures are logged loudly: a task exiting non-zero writes a
`Scheduled task failed: …` error log (task, command, exit code, command output) to
`storage/logs/laravel.log`, and each task's last output is kept in
`storage/logs/schedule-*.log`. That is why cron's own output can stay
redirected to `/dev/null`.

**Verify:**

```bash
php artisan schedule:list   # all eight tasks, each with "Next Due: ... from now"
```

## 2. Queue worker — exports, follow-ups, and notifications

`.env` sets `QUEUE_CONNECTION=database`, and critical background work is pushed
onto it:

- Asynchronous data exports (`ExportLeadsJob`, `ExportContactsJob`, `ExportCustomersJob`,
  `ExportOpportunitiesJob`, etc.). Because large exports can take time, export jobs declare
  `$timeout = 300` seconds. Consequently, supervisor and systemd process configurations
  use `TimeoutStopSec=310` and `stopwaitsecs=310` so graceful shutdown does not truncate a job.
- CRM follow-up dispatches, event notifications, and outbound mailables implementing
  `ShouldQueue` or `ShouldQueueAfterCommit`.

Failures land in the `failed_jobs` table and `storage/logs/laravel.log`
after the retries are spent.

Simplest (development):

```bash
php artisan queue:work --tries=3 --backoff=30 --sleep=1 --max-time=3600
```

Kept alive reliably under [Supervisor](https://laravel.com/docs/queues):

```ini
[program:operation_erp_worker]
command=php /path/to/Operation_ERP/artisan queue:work --tries=3 --backoff=30 --sleep=1 --max-time=3600
directory=/path/to/Operation_ERP
user=www-data
autostart=true
autorestart=true
startsecs=5
startretries=3
stopwaitsecs=310
stopsignal=TERM
redirect_stderr=true
stdout_logfile=/path/to/Operation_ERP/storage/logs/queue-worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=5
```

**Verify:**

```bash
php artisan queue:monitor database:default   # or inspect the jobs table
```

## 3. Running the installer

On a new host (or dev machine), run the portable installer without arguments — it
auto-detects the supervisor the host actually supports (systemd system, systemd `--user`,
supervisor, or cron fallback) and installs **both** the worker and the scheduler:

```bash
deploy/queue-worker/install-worker.sh
deploy/queue-worker/install-worker.sh status
```

Pass `--mode=` only when detection has chosen the wrong supervisor for a
reason you can name.

**`--mode=user` needs lingering enabled**, or both processes die with the
login that started them — installed, configured, and gone, with nothing
reporting an error. Auto-detection only selects user mode when lingering is
already on or it can enable it itself, so passing `--mode=user` manually
requires enabling it first:

```bash
loginctl enable-linger "$USER"
loginctl show-user "$USER" -p Linger   # must print Linger=yes
```

**If the install fails, re-run it.** A failed install undoes itself: every
file it wrote is restored or removed with the ownership and mode it arrived
with, every unit it created is stopped, units that already existed go back to
the state they were in before, and the manager is reloaded. Re-running is
idempotent.

The one case to inspect by hand is a run ending `ROLLBACK INCOMPLETE`: the
output names each operation it could not undo, usually because privilege was
lost mid-run. Check status:

```bash
deploy/queue-worker/install-worker.sh status
ls -l /etc/systemd/system/operation-erp-* ~/.config/systemd/user/operation-erp-*
```

**Removing it** is `deploy/queue-worker/install-worker.sh uninstall`. If running
under supervisor, stop the programs first:

```bash
sudo supervisorctl stop operation-erp-worker operation-erp-scheduler
deploy/queue-worker/install-worker.sh uninstall
```

## 4. Per-deploy checklist

```bash
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart                              # signals worker to reload code
deploy/queue-worker/install-worker.sh status           # check both worker and scheduler
```

Then confirm the two background processes are not merely installed but
actually running:

```bash
deploy/queue-worker/install-worker.sh status   # "is-active", not "installed"
php artisan schedule:list                      # verifies schedule declarations
```

Set `APP_DEBUG=false` in `.env` before serving production traffic — a public stack
trace exposes configuration values, SQL, and internal server paths.
