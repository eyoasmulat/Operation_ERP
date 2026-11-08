<?php

namespace App\Services\Workflow;

use App\Models\StatusTransition;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class WorkflowTransitionExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Entity Type',
        'From Status',
        'To Status',
        'Required Permission',
        'Required Fields',
        'Notify Targets',
        'Escalate After (Hours)',
        'Escalate Targets',
        'Actions',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'StatusTransitions';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  StatusTransition  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var StatusTransition $t */
        $t = $model;

        return [
            $t->type,
            $t->from_key,
            $t->to_key,
            $t->required_permission ?: '—',
            implode(', ', $t->required_fields ?? []),
            implode(', ', $t->notify_targets ?? []),
            $t->escalate_after_hours,
            implode(', ', $t->escalate_targets ?? []),
            implode(', ', $t->actions ?? []),
        ];
    }
}
