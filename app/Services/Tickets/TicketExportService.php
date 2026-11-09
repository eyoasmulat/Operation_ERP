<?php

namespace App\Services\Tickets;

use App\Models\Ticket;
use App\Services\StatusTransitions;
use App\Support\BaseDataTableExportService;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Model;

class TicketExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Ticket Number',
        'Title',
        'Type',
        'Kind',
        'Project',
        'Customer',
        'Owner',
        'Reporter',
        'Status',
        'Priority',
        'Severity',
        'Target Resolution Date',
        'Created At',
    ];

    public function __construct(
        private readonly StatusTransitions $statuses,
    ) {}

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Tickets';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  Ticket  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Ticket $t */
        $t = $model;
        $labels = $this->statuses->labels('ticket');

        return [
            $t->ticket_number,
            $t->title,
            $t->type?->name ?: '',
            $t->type?->kind ? ucfirst((string) $t->type->kind) : '',
            $t->project?->name ?: '',
            $t->customer?->displayName() ?: '',
            $t->owner?->name ?: 'Unassigned',
            $t->reporter?->name ?: '',
            $labels[$t->status] ?? ucfirst((string) $t->status),
            StatusTones::humanize((string) $t->priority),
            StatusTones::humanize((string) $t->severity),
            $t->target_resolution_on ? $t->target_resolution_on->format('Y-m-d') : '',
            $t->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }
}
