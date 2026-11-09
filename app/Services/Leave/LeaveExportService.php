<?php

namespace App\Services\Leave;

use App\Models\LeaveRequest;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class LeaveExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Request ID',
        'Employee Name',
        'Employee Number',
        'Department',
        'Leave Type',
        'Start Date',
        'End Date',
        'Days',
        'Half Day',
        'Status',
        'Reason',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'LeaveRequests';
    }

    /**
     * @param  LeaveRequest  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var LeaveRequest $r */
        $r = $model;

        $days = (float) $r->days;
        $daysStr = floor($days) === $days ? (string) (int) $days : number_format($days, 1);

        return [
            $r->id,
            $r->employee?->full_name ?? '',
            $r->employee?->employee_number ?? '',
            $r->employee?->organizationalUnit?->name ?? '',
            $r->type?->name ?? '',
            $r->start_date?->format('Y-m-d') ?? '',
            $r->end_date?->format('Y-m-d') ?? '',
            $daysStr,
            $r->is_half_day ? 'Yes' : 'No',
            ucfirst((string) $r->status),
            $r->reason ?? '',
            $r->created_at?->toDateTimeString() ?? '',
        ];
    }
}
