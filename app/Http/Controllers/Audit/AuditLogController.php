<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\AuditLogFilterRequest;
use App\Models\AuditLog;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Audit\AuditEventRegistry;
use App\Services\Audit\AuditLogQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function __construct(
        private readonly AuditLogQuery $audit,
        private readonly AuditAccessLogger $access,
    ) {}

    public function index(AuditLogFilterRequest $request): Response
    {
        $user = $request->user();

        $this->access->viewed('audit.viewed', null, $user, ['page' => 'index'], 'index');

        $options = $this->audit->options($user);
        $events = app(AuditEventRegistry::class);
        $actionLabels = collect($options['actions'] ?? [])
            ->mapWithKeys(fn(string $event) => [$event => $events->resolve($event)->label])
            ->all();

        return Inertia::render('audit/index', [
            'filters' => $request->filters(),
            'options' => $options,
            'actionLabels' => $actionLabels,
            'can' => [
                'export' => $user->can('audit_logs.export'),
                'sensitive' => $this->audit->canSeeSensitive($user),
            ],
            'exportLimit' => (int) config('audit.export.max_rows'),
        ]);
    }

    public function record(Request $request, string $type, int $id): Response
    {
        $user = $request->user();
        [$query, $label] = $this->audit->forRecord($user, $type, $id);

        $this->access->viewed('audit.viewed', null, $user, ['page' => 'record', 'type' => $type, 'id' => $id], "record:{$type}:{$id}");

        return Inertia::render('audit/record', [
            'record' => ['type' => $type, 'id' => $id, 'label' => $label],
            'logs' => $query
                ->paginate((int) config('audit.per_page', 25))
                ->withQueryString()
                ->through(fn(AuditLog $log) => $this->audit->present($log, $user)),
        ]);
    }

    /** JSON history of one record for the "History" tab on module pages. Keeps forRecord()'s 403/404 rules. */
    public function timeline(Request $request, string $type, int $id): JsonResponse
    {
        $user = $request->user();
        [$query, $label] = $this->audit->forRecord($user, $type, $id);

        $page = $query->paginate((int) config('audit.per_page', 25))
            ->through(fn(AuditLog $log) => $this->audit->present($log, $user));

        return response()->json([
            'record' => ['type' => $type, 'id' => $id, 'label' => $label],
            'entries' => $page->items(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
            'total' => $page->total(),
        ]);
    }

    /** One entry for the explorer's detail drawer. 404 when the viewer may not see it. */
    public function entry(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        return response()->json($this->audit->present($this->audit->find($user, $id), $user));
    }
}
