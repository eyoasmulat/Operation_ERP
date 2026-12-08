<?php

namespace App\Services\MonthlyPlans;

use App\Models\MonthlyPlanReport;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class MonthlyPlanReportExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Report Number',
        'Period Start',
        'Period End',
        'Status',
        'Owner',
        'Reviewer',
        'Submitted At',
        'Approved / Planned',
        'Missed',
        'Carried',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'MonthlyPlanReports';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  MonthlyPlanReport  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var MonthlyPlanReport $r */
        $r = $model;
        $metrics = $r->metrics_snapshot ?? [];
        $approved = $metrics['approved'] ?? 0;
        $planned = $metrics['planned'] ?? 0;
        $missed = $metrics['missed'] ?? 0;
        $carried = $metrics['carried'] ?? 0;

        return [
            $r->report_number,
            $r->period_start?->toDateString(),
            $r->period_end?->toDateString(),
            ucfirst($r->status),
            $r->owner?->name ?: '—',
            $r->reviewer?->name ?: '—',
            $r->submitted_at?->toDateTimeString() ?: '—',
            "{$approved}/{$planned}",
            $missed,
            $carried,
        ];
    }
}
