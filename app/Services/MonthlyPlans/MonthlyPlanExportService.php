<?php

namespace App\Services\MonthlyPlans;

use App\Models\MonthlyPlan;
use App\Services\StatusTransitions;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class MonthlyPlanExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Plan Number',
        'Title',
        'Scope',
        'Period Start',
        'Period End',
        'Owner',
        'Reviewer',
        'Status',
        'Commitments Count',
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
        return 'MonthlyPlans';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  MonthlyPlan  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var MonthlyPlan $p */
        $p = $model;
        $labels = $this->statuses->labels('monthly_plan');
        $scope = $p->project === null
            ? ($p->organizationalUnit?->name ?: '')
            : "{$p->project->project_number} · {$p->project->name}";

        return [
            $p->plan_number,
            $p->title ?: 'Untitled month',
            $scope,
            $p->period_start ? $p->period_start->format('Y-m-d') : '',
            $p->period_end ? $p->period_end->format('Y-m-d') : '',
            $p->owner?->name ?: '',
            $p->reviewer?->name ?: '',
            $labels[$p->status] ?? ucfirst((string) $p->status),
            (int) ($p->commitments_count ?? $p->commitments()->count()),
            $p->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }
}
