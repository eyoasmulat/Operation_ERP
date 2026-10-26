<?php

namespace App\Services\Audit;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Small helpers for the "someone looked at / took something" events: file downloads, exports and views.
 *
 * Downloads and exports are ALWAYS logged and fail closed (no audit entry, no file).
 * Views are deduplicated per person and subject, and never block the page.
 */
final class AuditAccessLogger
{
    /** Route name => download event, used to also log denied attempts on these routes. */
    public const DOWNLOAD_ROUTES = [
        'projects.documents.download' => 'project.document_downloaded',
        'employees.documents.download' => 'employee.document_downloaded',
        'tasks.attachments.download' => 'task.attachment_downloaded',
        'meetings.attachments.download' => 'meeting.attachment_downloaded',
        'weekly-plans.evidence.download' => 'weekly_plan.evidence_downloaded',
        'leave.attachment' => 'leave.document_downloaded',
        'crm.customers.documents.download' => 'crm.customer_document_downloaded',
    ];

    public function __construct(private readonly ActivityLogAuditTrail $trail) {}

    /**
     * @param  array<string, mixed>  $payload  filename, version, parent ids... never file contents
     */
    public function downloaded(string $event, Model $document, ?User $actor, array $payload = [], string $outcome = 'success'): void
    {
        $this->trail->write(
            action: $event,
            subjectType: $document->getMorphClass(),
            subjectId: $document->getKey(),
            after: $payload === [] ? null : $payload,
            actor: $actor,
            failClosed: true,
            outcome: $outcome,
        );
    }

    /** @param  array<string, mixed>  $payload */
    public function uploaded(string $event, Model $document, ?User $actor, array $payload = []): void
    {
        $this->downloaded($event, $document, $actor, $payload);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exported(string $report, array $filters, int $rows, ?User $actor): void
    {
        $this->trail->write(
            action: 'report.exported',
            subjectType: null,
            subjectId: null,
            after: ['report' => $report, 'filters' => $filters, 'rows' => $rows],
            actor: $actor,
            failClosed: true,
        );
    }

    /**
     * Writes a "viewed" entry at most once per person and subject inside the dedupe window.
     *
     * @param  array<string, mixed>|null  $payload
     */
    public function viewed(string $event, ?Model $subject, ?User $actor, ?array $payload = null, ?string $pageKey = null): void
    {
        if ($actor === null) {
            return;
        }

        $key = sprintf(
            'audit:viewed:%s:%s:%s',
            $actor->getKey(),
            $event,
            $subject !== null ? $subject->getMorphClass().':'.$subject->getKey() : ($pageKey ?? 'page'),
        );

        if (! Cache::add($key, 1, now()->addMinutes((int) config('audit.view_dedupe_minutes', 10)))) {
            return;
        }

        $this->trail->write(
            action: $event,
            subjectType: $subject?->getMorphClass(),
            subjectId: $subject?->getKey(),
            after: $payload,
            actor: $actor,
            failClosed: false,
        );
    }
}
