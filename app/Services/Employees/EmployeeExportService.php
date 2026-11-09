<?php

namespace App\Services\Employees;

use App\Models\EmployeeProfile;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class EmployeeExportService extends BaseDataTableExportService
{
    public function filenamePrefix(): string
    {
        return 'employees';
    }

    /**
     * @return list<string>
     */
    public function headers(): array
    {
        return [
            'Number',
            'Full Name',
            'Work Email',
            'Phone',
            'Job Title',
            'Unit',
            'Manager',
            'Status',
            'Start Date',
            'End Date',
            'Archived',
        ];
    }

    /**
     * @param  EmployeeProfile  $model
     * @return array<string, mixed>
     */
    public function row(Model $model): array
    {
        /** @var EmployeeProfile $model */
        return [
            'Number' => $model->employee_number,
            'Full Name' => $model->full_name,
            'Work Email' => $model->work_email ?? '',
            'Phone' => $model->phone ?? '',
            'Job Title' => $model->job_title ?? '',
            'Unit' => $model->organizationalUnit?->name ?? '',
            'Manager' => $model->manager?->full_name ?? '',
            'Status' => (string) $model->employment_status,
            'Start Date' => $model->start_date?->format('Y-m-d') ?? '',
            'End Date' => $model->end_date?->format('Y-m-d') ?? '',
            'Archived' => $model->deleted_at !== null ? 'Yes' : 'No',
        ];
    }
}
