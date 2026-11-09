<?php

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Support\BaseDataTableExportService;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Model;

class AttendanceExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Record ID',
        'Employee Name',
        'Employee Number',
        'Work Date',
        'Status',
        'Check In',
        'Check Out',
        'Break Minutes',
        'Worked Duration',
        'Late Minutes',
        'Schedule',
        'Source',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Attendance';
    }

    /**
     * @param  AttendanceRecord  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var AttendanceRecord $r */
        $r = $model;

        $worked = $r->workedMinutes();
        $workedLabel = $r->check_in_at === null
            ? ''
            : ($worked === null ? ($r->isOnBreak() ? 'On break' : 'In progress') : DataTableHtml::duration($worked));

        $sourceLabel = match ($r->source) {
            AttendanceRecord::SOURCE_MANUAL => 'Manual',
            AttendanceRecord::SOURCE_CORRECTION => 'Corrected',
            AttendanceRecord::SOURCE_TIMESHEET => 'Timesheet',
            AttendanceRecord::SOURCE_IMPORT => 'Imported',
            AttendanceRecord::SOURCE_TERMINAL => 'Terminal',
            default => 'Web',
        };

        return [
            $r->id,
            $r->employee?->full_name ?? '',
            $r->employee?->employee_number ?? '',
            $r->work_date?->format('Y-m-d') ?? '',
            str_replace('_', ' ', (string) $r->status),
            $r->check_in_at?->format('H:i') ?? '',
            $r->check_out_at?->format('H:i') ?? '',
            (int) $r->breakMinutes(),
            $workedLabel,
            (int) ($r->late_minutes ?? 0),
            $r->schedule_snapshot['name'] ?? 'Default',
            $sourceLabel,
            $r->created_at?->toDateTimeString() ?? '',
        ];
    }
}
