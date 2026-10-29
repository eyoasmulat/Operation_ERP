<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleAssignment;
use App\Services\Hr\WorkCalendar;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

/** Server-side tables of the Work schedules page: the schedules themselves and who they are assigned to. */
class WorkScheduleTableController extends Controller
{
    private const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    private const STATUS = [
        WorkSchedule::ACTIVE => ['Active', 'green'],
        WorkSchedule::INACTIVE => ['Configured, not active', 'amber'],
        WorkSchedule::REQUIRES_CONFIGURATION => ['Requires configuration', 'red'],
    ];

    public function __construct(private readonly WorkCalendar $calendar) {}

    public function schedules(): JsonResponse
    {
        $schedules = WorkSchedule::query()->orderByDesc('is_default')->orderBy('name');

        return DataTables::eloquent($schedules)
            ->addColumn('schedule', fn (WorkSchedule $s) => '<span class="inline-flex flex-wrap items-center gap-2"><span class="font-bold text-foreground">'.e($s->name).'</span>'
                .($s->is_default ? '<span class="inline-flex h-6 items-center rounded-md bg-secondary px-2 text-xs font-semibold text-secondary-foreground">Default</span>' : '').'</span>')
            ->addColumn('hours', function (WorkSchedule $s): string {
                if ($s->startTime() === null || $s->endTime() === null) {
                    return $this->dash();
                }

                return '<span class="font-medium text-foreground">'.e($s->startTime()).' to '.e($s->endTime()).'</span>'
                    .($s->crossesMidnight() ? ' <span class="text-muted-foreground">&middot; crosses midnight</span>' : '');
            })
            ->addColumn('days', fn (WorkSchedule $s) => $this->daysLabel($s))
            ->addColumn('grace', fn (WorkSchedule $s) => $s->grace_minutes === null ? $this->dash() : '<span class="text-foreground">'.e((string) $s->grace_minutes).' min</span>')
            ->addColumn('timezone', fn (WorkSchedule $s) => $s->timezone === null ? $this->dash() : '<span class="text-muted-foreground">'.e($s->timezone).'</span>')
            ->addColumn('status', fn (WorkSchedule $s) => DataTableHtml::badge(...self::STATUS[$s->status] ?? self::STATUS[WorkSchedule::REQUIRES_CONFIGURATION]))
            ->addColumn('actions', fn (WorkSchedule $s) => $this->actions($s))
            ->rawColumns(['schedule', 'hours', 'days', 'grace', 'timezone', 'status', 'actions'])
            ->only(['schedule', 'hours', 'days', 'grace', 'timezone', 'status', 'actions'])
            ->toJson();
    }

    public function assignments(): JsonResponse
    {
        $today = $this->calendar->today();

        // The default schedule is not stored as an assignment; it is listed first so the page shows the whole chain.
        $defaults = WorkSchedule::query()->where('is_default', true)->get()->map(fn (WorkSchedule $s) => [
            'schedule' => $s->name,
            'assigned_to' => 'Default',
            'from' => $s->created_at?->format('j M Y') ?? '-',
            'to' => null,
            'type' => 'Default',
            'id' => null,
            'open' => false,
            'title' => '',
        ]);

        $assignments = WorkScheduleAssignment::query()
            ->with(['schedule:id,name', 'employee:id,employee_number,full_name', 'unit:id,name'])
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->map(fn (WorkScheduleAssignment $a) => [
                'schedule' => $a->schedule?->name ?? '-',
                'assigned_to' => $a->employee_profile_id !== null ? ($a->employee?->full_name ?? '-') : ($a->unit?->name ?? '-'),
                'from' => $a->effective_from->format('j M Y'),
                'to' => $a->effective_to?->format('j M Y'),
                'type' => $a->employee_profile_id !== null ? 'Employee' : 'Unit',
                'id' => $a->id,
                'open' => $a->effective_to === null,
                'title' => $a->employee_profile_id !== null ? (string) $a->employee?->employee_number : '',
            ]);

        return DataTables::collection($defaults->concat($assignments)->values())
            ->editColumn('schedule', fn (array $row) => '<span class="font-bold text-foreground">'.e($row['schedule']).'</span>')
            ->editColumn('assigned_to', fn (array $row) => '<span class="text-foreground" title="'.e($row['title']).'">'.e($row['assigned_to']).'</span>')
            ->editColumn('from', fn (array $row) => '<span class="text-foreground">'.e($row['from']).'</span>')
            ->editColumn('to', fn (array $row) => $row['to'] === null ? '<span class="text-muted-foreground">Open</span>' : '<span class="text-foreground">'.e($row['to']).'</span>')
            ->editColumn('type', fn (array $row) => DataTableHtml::chip($row['type']))
            ->addColumn('actions', fn (array $row) => $row['open'] && $row['id'] !== null ? DataTableHtml::rowMenu(['id' => $row['id'], 'type' => strtolower($row['type'])]) : '')
            ->rawColumns(['schedule', 'assigned_to', 'from', 'to', 'type', 'actions'])
            ->only(['schedule', 'assigned_to', 'from', 'to', 'type', 'actions'])
            ->toJson();
    }

    private function actions(WorkSchedule $schedule): string
    {
        $edit = fn (string $label) => DataTableHtml::action('edit', $label, [
            'id' => $schedule->id,
            'name' => $schedule->name,
            'start-time' => $schedule->startTime() ?? '',
            'end-time' => $schedule->endTime() ?? '',
            'working-days' => implode(',', array_map('intval', (array) $schedule->working_days)),
            'grace-minutes' => $schedule->grace_minutes ?? '',
            'timezone' => $schedule->timezone ?? '',
            'break-minutes' => $schedule->break_minutes ?? 0,
            'is-default' => $schedule->is_default ? '1' : '0',
        ], 'link');

        if (! $schedule->isComplete()) {
            return DataTableHtml::dotted([$edit('Configure')]);
        }

        $buttons = [$edit('Edit')];

        if ($schedule->status === WorkSchedule::ACTIVE) {
            // The default schedule can never be switched off (people without their own schedule rely on it).
            if (! $schedule->is_default) {
                $buttons[] = DataTableHtml::post("/attendance/schedules/{$schedule->id}/deactivate", 'Deactivate', 'link');
            }
        } else {
            $buttons[] = DataTableHtml::post("/attendance/schedules/{$schedule->id}/activate", 'Activate', 'link');
        }

        return DataTableHtml::dotted($buttons);
    }

    /** "Mon–Fri" for a run of three or more days, otherwise the days listed ("Mon, Wed"). */
    private function daysLabel(WorkSchedule $schedule): string
    {
        $days = array_values(array_unique(array_map('intval', (array) $schedule->working_days)));
        sort($days);

        if ($days === []) {
            return $this->dash();
        }

        $runs = [];
        foreach ($days as $day) {
            $last = array_key_last($runs);

            if ($last !== null && $runs[$last][1] === $day - 1) {
                $runs[$last][1] = $day;
            } else {
                $runs[] = [$day, $day];
            }
        }

        $parts = array_map(fn (array $run) => match (true) {
            $run[1] - $run[0] >= 2 => self::DAYS[$run[0]].'–'.self::DAYS[$run[1]],
            $run[1] === $run[0] => self::DAYS[$run[0]],
            default => self::DAYS[$run[0]].', '.self::DAYS[$run[1]],
        }, $runs);

        return '<span class="text-muted-foreground">'.e(count($days) === 7 ? 'Every day' : implode(', ', $parts)).'</span>';
    }

    private function dash(): string
    {
        return '<span class="text-muted-foreground">&mdash;</span>';
    }
}
