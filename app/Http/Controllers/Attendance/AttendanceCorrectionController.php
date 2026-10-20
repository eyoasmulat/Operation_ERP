<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Attendance\ReviewCorrectionRequest;
use App\Http\Requests\Attendance\StoreCorrectionRequest;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Services\Attendance\AttendanceCorrectionService;
use App\Services\Attendance\AttendanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Attendance correction requests. Employees ask for a change to their own record (attendance.record);
 * people with attendance.manage over that employee decide. Routes are guarded by
 * AttendanceRecordPolicy / AttendanceCorrectionRequestPolicy; the lists only contain what the viewer may see.
 */
class AttendanceCorrectionController extends AccessController
{
    private const STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

    public function __construct(
        private readonly AttendanceCorrectionService $corrections,
        private readonly AttendanceService $attendance,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : 'pending';

        $requests = AttendanceCorrectionRequest::query()
            ->whereHas('record', fn (Builder $r) => $r->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'attendance.view')))
            ->where('status', $status)
            ->with(['record.employee:id,employee_number,full_name,user_id,deleted_at', 'record.breaks', 'requester:id,name', 'reviewer:id,name'])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (AttendanceCorrectionRequest $c) => [
                'id' => $c->id,
                'status' => $c->status,
                'work_date' => $c->record->work_date->toDateString(),
                'employee' => ['id' => $c->record->employee->id, 'name' => $c->record->employee->full_name, 'number' => $c->record->employee->employee_number],
                'reason' => $c->reason,
                'proposed' => $c->proposed,
                'current' => $this->attendance->snapshot($c->record),
                'requested_by' => $c->requester?->name,
                'requested_at' => $c->created_at?->toIso8601String(),
                'reviewed_by' => $c->reviewer?->name,
                'reviewed_at' => $c->reviewed_at?->toIso8601String(),
                'review_note' => $c->review_note,
                'can_review' => $actor->can('review', $c),
                'can_cancel' => $actor->can('cancel', $c),
            ]);

        return Inertia::render('attendance/corrections', [
            'requests' => $requests,
            'filters' => ['status' => $status],
            'statuses' => self::STATUSES,
        ]);
    }

    public function create(Request $request, AttendanceRecord $record): Response
    {
        $record->load(['employee:id,employee_number,full_name', 'breaks', 'correctionRequests' => fn ($q) => $q->where('status', 'pending')]);

        return Inertia::render('attendance/request-correction', [
            'record' => [
                'id' => $record->id,
                'work_date' => $record->work_date->toDateString(),
                'status' => $record->status,
                'check_in_at' => $record->check_in_at?->toIso8601String(),
                'check_out_at' => $record->check_out_at?->toIso8601String(),
                'note' => $record->note,
                'has_open_break' => $record->openBreak() !== null,
                'has_pending_request' => $record->correctionRequests->isNotEmpty(),
            ],
            'statuses' => array_values((array) config('hr.attendance.statuses')),
        ]);
    }

    public function store(StoreCorrectionRequest $request, AttendanceRecord $record): RedirectResponse
    {
        $data = $request->validated();

        try {
            $this->corrections->request($record, [
                'status' => $data['status'],
                'check_in_at' => $this->toCarbon($data['check_in_at'] ?? null),
                'check_out_at' => $this->toCarbon($data['check_out_at'] ?? null),
                'open_break_ended_at' => $this->toCarbon($data['open_break_ended_at'] ?? null),
                'note' => $data['note'] ?? null,
            ], $data['reason'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('attendance.corrections.index', ['status' => 'pending'])->with('status', 'Your correction request was sent for review.');
    }

    public function approve(ReviewCorrectionRequest $request, AttendanceCorrectionRequest $correction): RedirectResponse
    {
        try {
            $this->corrections->approve($correction, $request->user(), $request->validated('review_note'));
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Correction approved and applied. The original record is kept in its history.');
    }

    public function reject(ReviewCorrectionRequest $request, AttendanceCorrectionRequest $correction): RedirectResponse
    {
        try {
            $this->corrections->reject($correction, $request->user(), (string) $request->validated('review_note'));
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Correction request rejected.');
    }

    public function cancel(Request $request, AttendanceCorrectionRequest $correction): RedirectResponse
    {
        try {
            $this->corrections->cancel($correction, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Your correction request was withdrawn.');
    }
}
