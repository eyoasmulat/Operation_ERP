<?php

namespace App\Services\Performance;

use App\Models\PerformanceReview;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class PerformanceReviewExportService extends BaseDataTableExportService
{
    public function filenamePrefix(): string
    {
        return 'performance-reviews';
    }

    public function headers(): array
    {
        return [
            'ID',
            'Employee',
            'Employee Number',
            'Organizational Unit',
            'Review Title',
            'Cycle',
            'Period Start',
            'Period End',
            'Status',
            'Stage Due',
            'Overall Rating',
        ];
    }

    /**
     * @param  PerformanceReview  $model
     */
    public function row(Model $model): array
    {
        return [
            $model->id,
            $model->employee?->full_name ?? '—',
            $model->employee?->employee_number ?? '—',
            $model->employee?->organizationalUnit?->name ?? '—',
            $model->title ?? '—',
            $model->cycle?->name ?? '—',
            $model->period_start?->toDateString() ?? '—',
            $model->period_end?->toDateString() ?? '—',
            ucfirst($model->status),
            $model->currentStageDue() ?? '—',
            $model->overall_rating !== null ? (PerformanceReview::RATING_LABELS[$model->overall_rating] ?? (string) $model->overall_rating) : '—',
        ];
    }
}
