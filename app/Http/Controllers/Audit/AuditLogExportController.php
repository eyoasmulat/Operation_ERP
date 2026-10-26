<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\AuditLogFilterRequest;
use App\Models\AuditLog;
use App\Services\Audit\ActivityLogAuditTrail;
use App\Services\Audit\AuditLogQuery;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogExportController extends Controller
{
    private const HEADER = [
        'id', 'created_at_utc', 'actor', 'actor_id', 'module', 'event', 'severity', 'outcome', 'subject_type', 'subject_id',
        'description', 'reason', 'ip_address', 'request_id', 'batch_uuid', 'source', 'changed_fields', 'is_sensitive',
    ];

    public function __construct(
        private readonly AuditLogQuery $audit,
        private readonly ActivityLogAuditTrail $trail,
    ) {}

    public function __invoke(AuditLogFilterRequest $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->can('audit_logs.export'), 403);

        $filters = $request->filters();
        $query = $this->audit->list($user, $filters);
        $max = (int) config('audit.export.max_rows', 50000);
        $count = (clone $query)->reorder()->count();

        if ($count > $max) {
            throw ValidationException::withMessages([
                'export' => "This export would contain {$count} entries, more than the limit of {$max}. Narrow the filters (for example the date range or module) and try again.",
            ]);
        }

        // Fail closed: no audit entry, no export.
        $this->trail->write(
            action: 'audit.exported',
            subjectType: null,
            subjectId: null,
            after: ['filters' => $filters, 'row_count' => $count, 'format' => 'csv'],
            actor: $user,
            failClosed: true,
        );

        $filename = 'audit-log-'.now()->utc()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query, $user, $filters, $count): void {
            $hash = hash_init('sha256');
            $emit = function (array $cells) use ($hash): void {
                $line = $this->csvLine($cells);
                hash_update($hash, $line);
                echo $line;
            };

            $emit(self::HEADER);

            (clone $query)->reorder()->chunkByIdDesc(1000, function ($logs) use ($emit, $user): void {
                foreach ($logs as $log) {
                    $emit($this->row($log, $user));
                }
            });

            // The footer is not part of the hash it reports.
            $footer = [
                '# generated_by: '.$user->name.' (#'.$user->getKey().')',
                '# generated_at_utc: '.now()->utc()->toIso8601String(),
                '# filters: '.json_encode($filters, JSON_UNESCAPED_SLASHES),
                '# row_count: '.$count,
                '# sha256_of_content_above: '.hash_final($hash),
            ];

            echo implode("\n", $footer)."\n";
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return list<scalar|null> */
    private function row(AuditLog $log, $viewer): array
    {
        $row = $this->audit->present($log, $viewer);
        $fields = array_values(array_unique([...array_keys((array) $row['old']), ...array_keys((array) $row['new'])]));

        return [
            $row['id'], $log->created_at?->utc()->toIso8601String(), $row['actor'], $row['actor_id'], $row['module'], $row['action'],
            $row['severity'], $row['outcome'], $row['subject']['type'], $row['subject']['id'], $row['description'], $row['reason'],
            $row['ip_address'], $row['request_id'], $row['batch_uuid'], $row['source'], implode('|', $fields), $row['is_sensitive'] ? 'yes' : 'no',
        ];
    }

    /** @param  list<scalar|null>  $cells */
    private function csvLine(array $cells): string
    {
        $stream = fopen('php://memory', 'r+');
        // Cells starting with = + - @ are prefixed so spreadsheets never run them as formulas.
        fputcsv($stream, array_map(
            fn ($cell) => is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) === 1 ? "'".$cell : $cell,
            $cells,
        ), ',', '"', '');
        rewind($stream);
        $line = (string) stream_get_contents($stream);
        fclose($stream);

        return $line;
    }
}
