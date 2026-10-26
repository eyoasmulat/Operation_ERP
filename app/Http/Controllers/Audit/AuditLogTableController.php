<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\AuditLogFilterRequest;
use App\Models\AuditLog;
use App\Services\Audit\AuditLogQuery;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class AuditLogTableController extends Controller
{
    private const SEVERITY_TONES = ['info' => 'slate', 'notice' => 'indigo', 'warning' => 'amber', 'critical' => 'red'];

    public function __construct(private readonly AuditLogQuery $audit) {}

    public function __invoke(AuditLogFilterRequest $request): JsonResponse
    {
        $viewer = $request->user();
        $query = $this->audit->list($viewer, $request->filters());

        return DataTables::eloquent($query)
            ->addColumn('when', fn (AuditLog $log) => '<span class="whitespace-nowrap text-muted-foreground">'.e($log->created_at?->format('Y-m-d H:i:s') ?? '—').'</span>')
            ->addColumn('actor', fn (AuditLog $log) => e($log->causer_id === null ? 'System' : ($log->causer?->name ?? 'Deleted user #'.$log->causer_id)))
            ->addColumn('event', function (AuditLog $log): string {
                $row = $this->audit->present($log);

                return '<div class="min-w-0"><div class="font-medium text-foreground">'.e((string) $row['label']).'</div>'
                    .'<div class="font-mono text-xs text-muted-foreground">'.e((string) $row['action']).'</div></div>';
            })
            ->addColumn('subject', function (AuditLog $log): string {
                $row = $this->audit->present($log);
                $label = e($row['subject']['type'].' #'.($row['subject']['id'] ?? '—'));

                return '<span class="text-xs text-muted-foreground">'.$label.'</span>';
            })
            ->addColumn('severity', fn (AuditLog $log) => '<span class="inline-flex flex-wrap items-center gap-1.5">'
                .DataTableHtml::badge((string) ($log->severity ?? 'info'), self::SEVERITY_TONES[$log->severity ?? 'info'] ?? 'slate')
                .($log->is_sensitive ? DataTableHtml::badge('sensitive', 'amber') : '').'</span>')
            ->addColumn('outcome', fn (AuditLog $log) => DataTableHtml::badge((string) ($log->outcome ?? 'success'), ($log->outcome ?? 'success') === 'success' ? 'green' : 'red'))
            ->addColumn('ip', fn (AuditLog $log) => '<span class="font-mono text-xs text-muted-foreground">'.e($log->ip_address ?? '—').'</span>')
            ->addColumn('actions', fn (AuditLog $log) => '<button type="button" data-action="open" data-id="'.e((string) $log->id).'" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-primary hover:bg-secondary focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none">Details</button>')
            // Filtering is done by AuditLogQuery (including the search box); skip Yajra's own column search.
            ->filter(function ($query): void {
                //
            })
            ->rawColumns(['when', 'event', 'subject', 'severity', 'outcome', 'ip', 'actions'])
            ->only(['when', 'actor', 'event', 'subject', 'severity', 'outcome', 'ip', 'actions'])
            ->toJson();
    }
}
