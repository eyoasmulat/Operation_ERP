<?php

namespace App\Services\Employees;

use App\Models\EmployeeLifecycleTemplate;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class LifecycleTemplateExportService extends BaseDataTableExportService
{
    public function filenamePrefix(): string
    {
        return 'lifecycle-templates';
    }

    /**
     * @return list<string>
     */
    public function headers(): array
    {
        return [
            'Name',
            'Code',
            'Type',
            'Status',
            'Default',
            'Steps Count',
            'Cases Count',
            'Description',
        ];
    }

    /**
     * @param  EmployeeLifecycleTemplate  $model
     * @return array<string, mixed>
     */
    public function row(Model $model): array
    {
        /** @var EmployeeLifecycleTemplate $model */
        return [
            'Name' => $model->name,
            'Code' => $model->code,
            'Type' => ucfirst($model->type),
            'Status' => $model->is_active ? 'Active' : 'Inactive',
            'Default' => $model->is_default ? 'Yes' : 'No',
            'Steps Count' => (int) ($model->steps_count ?? $model->steps()->count()),
            'Cases Count' => (int) ($model->cases_count ?? $model->cases()->count()),
            'Description' => $model->description ?? '',
        ];
    }
}
