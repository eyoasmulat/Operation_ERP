<?php

namespace App\Services\Performance;

use App\Models\PerformanceCycle;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class PerformanceCycleExportService extends BaseDataTableExportService
{
    public function filenamePrefix(): string
    {
        return 'performance-cycles';
    }

    public function headers(): array
    {
        return [
            'ID',
            'Cycle Name',
            'Period Start',
            'Period End',
            'Status',
            'Reviews Count',
            'Released Count',
            'Progress (%)',
            'Self Assessment Due',
            'Manager Due',
            'Approval Due',
        ];
    }

    /**
     * @param  PerformanceCycle  $model
     */
    public function row(Model $model): array
    {
        $progress = $model->reviews_count > 0 ? round(($model->released_count / $model->reviews_count) * 100, 1) : 0;

        return [
            $model->id,
            $model->name,
            $model->period_start?->toDateString() ?? '—',
            $model->period_end?->toDateString() ?? '—',
            ucfirst($model->status),
            $model->reviews_count ?? 0,
            $model->released_count ?? 0,
            $progress.'%',
            $model->self_assessment_due?->toDateString() ?? '—',
            $model->manager_due?->toDateString() ?? '—',
            $model->approval_due?->toDateString() ?? '—',
        ];
    }
}
