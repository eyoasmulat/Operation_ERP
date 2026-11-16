<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditEventRegistry;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class MyActivityController extends Controller
{


    public function __invoke(Request $request): Response|JsonResponse
    {
        $user = $request->user();

        if (!$request->header('X-Inertia') && in_array($request->query('table'), ['logins', 'actions'], true)) {
            return $request->query('table') === 'logins'
                ? $this->loginsData($request, $user)
                : $this->actionsData($request, $user);
        }

        // Summary counts stay separate from the tables, which load their rows in small server-side pages.
        $mine = fn(): Builder => $this->mine($user);
        $since = now()->subDays(30);
        $latestLogin = $mine()->whereIn('event', ['auth.login'])->latest('id')->first(['created_at', 'ip_address']);

        return Inertia::render('audit/my-activity', [
            'filters' => $this->period($request),
            'summary' => [
                'logins_30d' => $mine()->whereIn('event', ['auth.login'])->where('created_at', '>=', $since)->count(),
                'actions_30d' => $mine()->whereNotIn('event', ['auth.login', 'auth.logout'])->where('created_at', '>=', $since)->count(),
                'failed_30d' => $mine()->whereNotIn('event', ['auth.login', 'auth.logout'])->whereIn('outcome', ['denied', 'failed'])->where('created_at', '>=', $since)->count(),
                'last_login_at' => $latestLogin?->created_at?->toIso8601String(),
                'last_login_ip' => $latestLogin?->ip_address,
            ],
        ]);
    }

    private function loginsData(Request $request, User $user): JsonResponse
    {        // Login table: only this user's sign-ins, with date filtering, search, and DataTables paging.
        $query = $this->mine($user)->whereIn('event', ['auth.login'])->latest('id');
        $this->applyPeriod($query, $request);

        return DataTables::eloquent($query)
            ->filter(fn(Builder $q) => $this->applySearch($q, $request, ['ip_address', 'user_agent']))
            ->editColumn('created_at', fn(AuditLog $log) => $this->localDatetimeHtml($log))
            ->editColumn('ip_address', fn(AuditLog $log) => '<span class="font-mono text-xs text-muted-foreground">' . e($log->ip_address ?? '—') . '</span>')
            ->addColumn('device', function (AuditLog $log): string {
                $raw = (string) ($log->user_agent ?? '');

                if ($raw === '') {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                $info = $this->inspectUserAgent($raw);

                return '<div class="min-w-0" title="' . e($raw) . '">'
                    . '<div class="flex flex-wrap items-center gap-1.5">'
                    . '<span class="inline-flex items-center rounded-md bg-secondary px-2 py-0.5 text-xs font-semibold text-foreground">' . e($info['device_type']) . '</span>'
                    . '<span class="text-xs font-medium text-foreground">' . e($info['device']) . '</span>'
                    . '</div>'
                    . '</div>';
            })
            ->editColumn('user_agent', function (AuditLog $log): string {
                $raw = (string) ($log->user_agent ?? '');

                if ($raw === '') {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                $info = $this->inspectUserAgent($raw);

                return '<div class="min-w-0">'
                    . '<div class="text-xs font-medium text-foreground">' . e($info['browser']) . '</div>'
                    . '<div class="mt-0.5 max-w-xs truncate font-mono text-[11px] text-muted-foreground" title="' . e($raw) . '">' . e($raw) . '</div>'
                    . '</div>';
            })
            ->rawColumns(['created_at', 'ip_address', 'device', 'user_agent'])
            ->only(['created_at', 'ip_address', 'device', 'user_agent'])
            ->toJson();
    }

    private function actionsData(Request $request, User $user): JsonResponse
    {
        // Actions exclude sign-in/out events and can additionally be narrowed by outcome.
        $events = app(AuditEventRegistry::class);
        $query = $this->mine($user)->whereNotIn('event', ['auth.login', 'auth.logout'])->latest('id');
        $filters = $request->validate([
            'outcome' => ['nullable', 'string', 'in:success,denied,failed'],
        ]);
        $this->applyPeriod($query, $request);
        $outcome = (string) ($filters['outcome'] ?? '');

        if ($outcome === 'success') {
            $query->where(fn(Builder $q) => $q->where('outcome', 'success')->orWhereNull('outcome'));
        } elseif (in_array($outcome, ['denied', 'failed'], true)) {
            $query->where('outcome', $outcome);
        }

        return DataTables::eloquent($query)
            ->filter(fn(Builder $q) => $this->applySearch($q, $request, ['event', 'description', 'subject_type', 'outcome', 'ip_address']))
            ->editColumn('created_at', fn(AuditLog $log) => $this->localDatetimeHtml($log))
            ->editColumn('event', function (AuditLog $log) use ($events): string {
                $label = filled($log->event) ? $events->resolve((string) $log->event)->label : ($log->description ?: 'Activity');
                $desc = (string) ($log->description ?? '');
                $sub = $desc !== '' && $desc !== $label
                    ? '<div class="text-xs text-muted-foreground">' . e($desc) . '</div>'
                    : '';

                return '<div class="min-w-0"><div class="font-medium text-foreground">' . e((string) $label) . '</div>' . $sub . '</div>';
            })
            ->editColumn('subject_type', fn(AuditLog $log) => '<span class="text-xs text-muted-foreground">' . e($this->formatSubject($log)) . '</span>')
            ->editColumn('outcome', function (AuditLog $log): string {
                $status = (string) ($log->outcome ?? 'success');

                return DataTableHtml::badge(Str::headline($status), $status === 'success' ? 'green' : 'red');
            })
            ->rawColumns(['created_at', 'event', 'subject_type', 'outcome'])
            ->only(['created_at', 'event', 'subject_type', 'outcome'])
            ->toJson();
    }

    /**
     * Build the base activity query scoped to one user so their page never includes another person's records.
     *
     * @return Builder<AuditLog>
     */
    private function mine(User $user): Builder
    {
        // Scope every activity query to the currently signed-in user.
        return AuditLog::query()
            ->where('causer_type', $user->getMorphClass())
            ->where('causer_id', $user->getKey());
    }

    /**
     * Validate and normalize optional start and end dates from the request.
     *
     * @return array{from: string, to: string}
     */
    private function period(Request $request): array
    {
        // Validate optional date filters before they are used in a page or table query.
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return [
            'from' => (string) ($filters['from'] ?? ''),
            'to' => (string) ($filters['to'] ?? ''),
        ];
    }

    /**
     * Add the selected date range to an activity query, including the full end date.
     */
    private function applyPeriod(Builder $query, Request $request): void
    {
        ['from' => $from, 'to' => $to] = $this->period($request);

        // Use an exclusive next-day boundary so the whole selected end date is included.
        if ($from !== '') {
            $query->where('created_at', '>=', $from);
        }

        if ($to !== '') {
            $query->where('created_at', '<', \Illuminate\Support\Carbon::parse($to)->addDay()->startOfDay());
        }
    }

    /**
     * Apply the user's search term across the specified activity columns.
     *
     * @param  Builder<AuditLog>  $query
     * @param  list<string>  $columns
     */
    private function applySearch(Builder $query, Request $request, array $columns): void
    {
        // Accept both DataTables' nested search.value and a simple search parameter.
        $keyword = is_array($request->input('search'))
            ? trim((string) ($request->input('search.value') ?? ''))
            : trim((string) ($request->input('search') ?? ''));

        if ($keyword === '') {
            return;
        }

        $like = '%' . mb_strtolower($keyword) . '%';

        $query->where(function (Builder $w) use ($columns, $like): void {
            foreach ($columns as $column) {
                $w->orWhereRaw("LOWER(COALESCE({$column}, '')) LIKE ?", [$like]);
            }
        });
    }

    /**
     * Format an audit timestamp as a time element that the frontend displays in the viewer's local timezone.
     */
    private function localDatetimeHtml(AuditLog $log): string
    {
        if (!$log->created_at) {
            return '<span class="text-muted-foreground">—</span>';
        }

        return '<time data-local-datetime datetime="' . e($log->created_at->toIso8601String()) . '" class="whitespace-nowrap text-muted-foreground">'
            . e($log->created_at->format('Y-m-d H:i'))
            . '</time>';
    }

    /**
     * Make a readable record label, such as "Project #12", from an audit entry's subject fields.
     */
    private function formatSubject(AuditLog $log): string
    {
        $type = Str::headline(class_basename((string) $log->subject_type));

        if ($type !== '') {
            return $log->subject_id !== null ? $type . ' #' . $log->subject_id : $type;
        }

        return $log->subject_id !== null ? 'Record #' . $log->subject_id : '—';
    }

    /**
     * Infer the device category, operating system, and browser from the sign-in user-agent string.
     *
     * @return array{device_type: string, device: string, browser: string}
     */
    private function inspectUserAgent(string $userAgent): array
    {
        if ($userAgent === '') {
            return ['device_type' => 'Unknown', 'device' => '—', 'browser' => '—'];
        }

        $isCli = str_contains(strtolower($userAgent), 'curl') || str_contains($userAgent, 'Postman') || str_contains(strtolower($userAgent), 'insomnia');

        $deviceType = match (true) {
            $isCli => 'API / CLI',
            str_contains($userAgent, 'iPad'), str_contains($userAgent, 'Tablet'), (str_contains($userAgent, 'Android') && !str_contains($userAgent, 'Mobile')) => 'Tablet',
            str_contains($userAgent, 'iPhone'), str_contains($userAgent, 'Android'), str_contains($userAgent, 'Mobile') => 'Mobile',
            str_contains($userAgent, 'Windows'), str_contains($userAgent, 'Macintosh'), str_contains($userAgent, 'Mac OS'), str_contains($userAgent, 'Linux'), str_contains($userAgent, 'CrOS') => 'Desktop',
            default => 'Device',
        };

        $os = match (true) {
            str_contains($userAgent, 'Windows NT 10.0') => 'Windows 10/11',
            str_contains($userAgent, 'Windows NT 6.3') => 'Windows 8.1',
            str_contains($userAgent, 'Windows NT 6.2') => 'Windows 8',
            str_contains($userAgent, 'Windows NT 6.1') => 'Windows 7',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'iPhone') => preg_match('/OS (\d+[_\d]*)/', $userAgent, $m) ? 'iPhone (iOS ' . str_replace('_', '.', $m[1]) . ')' : 'iPhone (iOS)',
            str_contains($userAgent, 'iPad') => preg_match('/OS (\d+[_\d]*)/', $userAgent, $m) ? 'iPad (iPadOS ' . str_replace('_', '.', $m[1]) . ')' : 'iPad (iPadOS)',
            str_contains($userAgent, 'Android') => preg_match('/Android\s+([0-9.]+)(?:;\s*([^;)]+))?/', $userAgent, $m)
                ? trim('Android ' . $m[1] . (isset($m[2]) && !str_contains($m[2], 'Build') ? ' · ' . $m[2] : ''))
                : 'Android',
            str_contains($userAgent, 'CrOS') => 'ChromeOS',
            str_contains($userAgent, 'Macintosh'), str_contains($userAgent, 'Mac OS') => preg_match('/Mac OS X (\d+[_\d]*)/', $userAgent, $m)
                ? 'Mac (macOS ' . str_replace('_', '.', $m[1]) . ')'
                : 'Mac (macOS)',
            str_contains($userAgent, 'Ubuntu') => 'Ubuntu Linux',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => $isCli ? 'Command line / API client' : 'Unknown OS',
        };

        $arch = match (true) {
            str_contains($userAgent, 'Win64'), str_contains($userAgent, 'x64'), str_contains($userAgent, 'x86_64') => '64-bit',
            str_contains($userAgent, 'arm64'), str_contains($userAgent, 'aarch64') => 'ARM64',
            default => null,
        };

        $device = $arch && !str_contains($os, $arch) ? "{$os} ({$arch})" : $os;

        $browser = match (true) {
            preg_match('/Edg\/(\d+)/', $userAgent, $m) === 1 => 'Edge ' . $m[1],
            preg_match('/(?:OPR|Opera)\/(\d+)/', $userAgent, $m) === 1 => 'Opera ' . $m[1],
            preg_match('/Chrome\/(\d+)/', $userAgent, $m) === 1 => 'Chrome ' . $m[1],
            preg_match('/Firefox\/(\d+)/', $userAgent, $m) === 1 => 'Firefox ' . $m[1],
            str_contains($userAgent, 'Safari/') && preg_match('/Version\/(\d+(?:\.\d+)?)/', $userAgent, $m) === 1 => 'Safari ' . $m[1],
            str_contains($userAgent, 'Safari/') => 'Safari',
            preg_match('/curl\/([\d.]+)/i', $userAgent, $m) === 1 => 'cURL ' . $m[1],
            preg_match('/PostmanRuntime\/([\d.]+)/i', $userAgent, $m) === 1 => 'Postman ' . $m[1],
            default => Str::limit($userAgent, 40),
        };

        return [
            'device_type' => $deviceType,
            'device' => $device,
            'browser' => $browser,
        ];
    }
}
