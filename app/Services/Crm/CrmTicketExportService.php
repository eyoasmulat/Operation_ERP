<?php

namespace App\Services\Crm;

use App\Models\Ticket;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class CrmTicketExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Ticket Number',
        'Title',
        'Customer',
        'Contact',
        'Type',
        'Priority',
        'Status',
        'Channel',
        'First Response At',
        'SLA Response Due',
        'SLA Status',
        'Reported On',
        'Target Resolution On',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'CRM Tickets';
    }

    /**
     * @param  Ticket  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Ticket $t */
        $t = $model;
        $meta = $t->crmMeta;

        return [
            $t->ticket_number,
            $t->title,
            $t->customer?->displayName(),
            $meta?->contact?->fullName(),
            $t->type?->name,
            ucfirst($t->priority),
            ucfirst($t->status),
            $meta?->channel ? (CrmTicketService::CHANNELS[$meta->channel] ?? $meta->channel) : null,
            ($t->first_responded_at ?? $meta?->first_response_at)?->toIso8601String(),
            ($t->first_response_due_at ?? $meta?->sla_response_due_at)?->toIso8601String(),
            $meta ? $meta->slaStatus() : $t->sla_status,
            $t->reported_on?->toDateString(),
            $t->target_resolution_on?->toDateString(),
        ];
    }
}
