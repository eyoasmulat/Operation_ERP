<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Attendance\ReviewCorrectionRequest;
use App\Http\Requests\Attendance\StoreCorrectionRequest;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Services\Attendance\AttendanceCorrectionService;
use App\Services\Attendance\AttendanceService;
use App\Services\Hr\WorkCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AttendanceCorrectionController extends AccessController
{
    private const STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

    public function __construct(
        private readonly AttendanceCorrectionService $corrections,
        private readonly AttendanceService $attendance,
        private readonly WorkCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $status = in_array($request->query('status'), [...self::STATUSES, 'all'], true) ? (string) $request->query('status') : 'pending';

        $month = (string) $request->query('month', '');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            $month = $this->calendar->localNow()->format('Y-m');
        }

        $counts = AttendanceCorrectionRequest::query()
            ->visibleTo($actor)
            ->reorder()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Inertia::render('attendance/corrections', [
            'filters' => ['status' => $status, 'month' => $month],
            'counts' => collect(self::STATUSES)->mapWithKeys(fn (string $s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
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
                'break_minutes' => $record->breakMinutes(),
                'source' => $record->source,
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
