<?php

namespace App\Services\Performance;

use App\Models\PerformanceGoal;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class PerformanceGoalExportService extends BaseDataTableExportService
{
    public function filenamePrefix(): string
    {
        return 'performance-goals';
    }

    public function headers(): array
    {
        return [
            'ID',
            'Title',
            'Type',
            'Owner',
            'Status',
            'Progress (%)',
            'Target Type',
            'Target Value',
            'Deadline',
            'Weight',
        ];
    }

    /**
     * @param  PerformanceGoal  $model
     */
    public function row(Model $model): array
    {
        return [
            $model->id,
            $model->title,
            $model->isTeam() ? 'Team' : 'Employee',
            $model->isTeam() ? ($model->unit?->name ?? '—') : ($model->employee?->full_name ?? '—'),
            ucfirst(str_replace('_', ' ', $model->status)),
            $model->progressPercent().'%',
            $model->target_type ?? '—',
            $model->target_value ?? '—',
            $model->deadline?->toDateString() ?? '—',
            $model->weight !== null ? $model->weight.'%' : '—',
        ];
    }
}
