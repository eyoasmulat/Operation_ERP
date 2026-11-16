<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\AuditLogFilterRequest;
use App\Models\AuditLog;
use App\Services\Audit\AuditLogQuery;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class AuditLogTableController extends Controller
{
    private const SEVERITY_TONES = ['info' => 'slate', 'notice' => 'indigo', 'warning' => 'amber', 'critical' => 'red'];

    public function __construct(private readonly AuditLogQuery $audit)
    {
    }

    public function __invoke(AuditLogFilterRequest $request): JsonResponse
    {
        $viewer = $request->user();
        $query = $this->audit->list($viewer, $request->filters());
        $presented = [];
        $present = function (AuditLog $log) use ($viewer, &$presented): array {
            return $presented[$log->id] ??= $this->audit->present($log, $viewer);
        };

        return DataTables::eloquent($query)
            ->addColumn('when', fn(AuditLog $log) => '<span class="whitespace-nowrap text-muted-foreground">' . e($log->created_at?->format('Y-m-d H:i:s') ?? '—') . '</span>')
            ->addColumn('actor', fn(AuditLog $log) => e($log->causer_id === null ? 'System' : ($log->causer?->name ?? 'Deleted user #' . $log->causer_id)))
            ->addColumn('event', function (AuditLog $log) use ($present): string {
                $row = $present($log);

                return '<div class="min-w-0"><div class="font-medium text-foreground">' . e((string) $row['label']) . '</div>'
                    . '<div class="font-mono text-xs text-muted-foreground">' . e((string) $row['action']) . '</div></div>';
            })
            ->addColumn('subject', function (AuditLog $log) use ($present): string {
                $row = $present($log);
                $type = Str::headline((string) ($row['subject']['type'] ?? ''));
                $id = $row['subject']['id'] ?? null;

                if ($type === '' && $id === null) {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                $label = $type !== ''
                    ? ($id !== null ? $type . ' #' . $id : $type)
                    : 'Record #' . $id;

                return '<span class="text-xs text-muted-foreground">' . e($label) . '</span>';
            })
            ->addColumn('old', function (AuditLog $log) use ($present): string {
                $row = $present($log);

                return $this->formatChangesCell($log, $row['old'] ?? null, (bool) ($row['masked'] ?? false), 'text-red-700');
            })
            ->addColumn('new', function (AuditLog $log) use ($present): string {
                $row = $present($log);

                return $this->formatChangesCell($log, $row['new'] ?? null, (bool) ($row['masked'] ?? false), 'text-emerald-700');
            })
            ->addColumn('severity', function (AuditLog $log): string {
                $severity = (string) ($log->severity ?? 'info');

                return '<span class="inline-flex flex-wrap items-center gap-1.5">'
                    . DataTableHtml::badge(Str::headline($severity), self::SEVERITY_TONES[$severity] ?? 'slate')
                    . ($log->is_sensitive ? DataTableHtml::badge('Sensitive', 'amber') : '') . '</span>';
            })
            ->addColumn('outcome', function (AuditLog $log): string {
                $outcome = (string) ($log->outcome ?? 'success');

                return DataTableHtml::badge(Str::headline($outcome), $outcome === 'success' ? 'green' : 'red');
            })
            ->addColumn('ip', fn(AuditLog $log) => '<span class="font-mono text-xs text-muted-foreground">' . e($log->ip_address ?? '—') . '</span>')
            ->addColumn('actions', fn(AuditLog $log) => '<button type="button" data-action="open" data-id="' . e((string) $log->id) . '" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-primary hover:bg-secondary focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none">Details</button>')
            // Filtering is done by AuditLogQuery (including the search box); skip Yajra's own column search.
            ->filter(function ($query): void {
                //
            })
            ->rawColumns(['when', 'event', 'subject', 'old', 'new', 'severity', 'outcome', 'ip', 'actions'])
            ->only(['when', 'actor', 'event', 'subject', 'old', 'new', 'severity', 'outcome', 'ip', 'actions'])
            ->toJson();
    }

    private function formatChangesCell(AuditLog $log, mixed $values, bool $masked, string $toneClass): string
    {
        if ($masked) {
            return '<span class="text-xs italic text-muted-foreground">Restricted</span>';
        }

        if (!is_array($values) || $values === []) {
            return '<span class="text-xs text-muted-foreground">—</span>';
        }

        $redacted = (string) config('audit.redacted_value', '[REDACTED]');
        $items = [];
        $total = count($values);
        $shown = 0;

        foreach ($values as $field => $value) {
            if ($shown >= 3) {
                break;
            }

            $label = Str::headline(Str::replaceEnd('_id', '', (string) $field));
            $formatted = $this->formatFieldValue($value, $redacted);

            $items[] = '<div class="truncate text-xs leading-snug">'
                . '<span class="font-medium text-muted-foreground">' . e($label) . ':</span> '
                . '<span class="' . $toneClass . '">' . $formatted . '</span>'
                . '</div>';
            $shown++;
        }

        $more = $total > 3
            ? '<button type="button" data-action="diff" data-id="' . e((string) $log->id) . '" class="mt-0.5 text-[11px] font-semibold text-primary hover:underline">+' . ($total - 3) . ' more</button>' : '';

        return '<div class="max-w-[220px] space-y-0.5">' . implode('', $items) . $more . '</div>';
    }

    private function formatFieldValue(mixed $value, string $redacted): string
    {
        if ($value === $redacted) {
            return '<span class="inline-flex items-center rounded-full bg-muted px-1.5 py-0.2 text-[11px] font-semibold text-muted-foreground">redacted</span>';
        }

        if ($value === null || $value === '') {
            return '<span class="text-muted-foreground">—</span>';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            return e(count($value) . ' ' . Str::plural('item', count($value)));
        }

        $text = (string) $value;
        if (preg_match('/^[a-z]+(_[a-z]+)+$/', $text) === 1) {
            $text = Str::headline($text);
        }

        return e(Str::limit($text, 36));
    }
}
