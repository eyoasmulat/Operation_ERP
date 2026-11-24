<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Leave\RecordLeaveReturnRequest;
use App\Http\Requests\Leave\ReviewLeaveRequest;
use App\Http\Requests\Leave\SubmitLeaveRequest;
use App\Models\EmployeeProfile;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Hr\WorkCalendar;
use App\Services\Leave\LeaveBalanceService;
use App\Services\Leave\LeaveService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class LeaveRequestController extends AccessController
{
    private const STATUSES = [
        LeaveRequest::PENDING,
        LeaveRequest::APPROVED,
        LeaveRequest::REJECTED,
        LeaveRequest::CANCELLED,
    ];

    public function __construct(
        private readonly LeaveService $leave,
        private readonly LeaveBalanceService $balances,
        private readonly WorkCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $own = $actor->employeeProfile;

        $status = in_array($request->query('status'), self::STATUSES, true)
            ? (string) $request->query('status')
            : '';

        $typeId = $request->integer('leave_type') ?: null;
        $employeeId = $request->integer('employee') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $year = $request->integer('year') ?: (int) $this->calendar->localNow()->year;
        $mine = $request->boolean('mine');

        $reachable = fn (string $permission): Builder => LeaveRequest::query()
            ->whereHas(
                'employee',
                fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, $permission)
            );

        $requests = $reachable('leave.view')
            ->with([
                'employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at',
                'type:id,name',
            ])
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($typeId !== null, fn (Builder $q) => $q->where('leave_type_id', $typeId))
            ->when($employeeId !== null, fn (Builder $q) => $q->where('employee_profile_id', $employeeId))
            ->when(
                $unitId !== null,
                fn (Builder $q) => $q->whereHas(
                    'employee',
                    fn (Builder $e) => $e->withTrashed()->where('organizational_unit_id', $unitId)
                )
            )
            ->when(
                $mine,
                fn (Builder $q) => $own === null
                    ? $q->whereRaw('1 = 0')
                    : $q->where('employee_profile_id', $own->getKey())
            )
            ->where('start_date', '<=', sprintf('%04d-12-31', $year))
            ->where('end_date', '>=', sprintf('%04d-01-01', $year))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (LeaveRequest $r) => [
                'id' => $r->id,
                'employee' => [
                    'id' => $r->employee->id,
                    'name' => $r->employee->full_name,
                    'number' => $r->employee->employee_number,
                ],
                'type' => $r->type->name,
                'start_date' => $r->start_date->toDateString(),
                'end_date' => $r->end_date->toDateString(),
                'days' => $r->days,
                'is_half_day' => $r->is_half_day,
                'status' => $r->status,
                'can_decide' => $actor->can('approve', $r),
            ]);

        $target = $own;

        if ($employeeId !== null) {
            $candidate = EmployeeProfile::withTrashed()->find($employeeId);

            if ($candidate !== null && $actor->can('leave.view', $candidate)) {
                $target = $candidate;
            }
        }

        // Count pending requests that this user can review.
        $awaiting = $actor->can('leave.approve')
            ? $reachable('leave.approve')
                ->where('status', LeaveRequest::PENDING)
                ->when(
                    $own !== null,
                    fn (Builder $q) => $q->where('employee_profile_id', '!=', $own->getKey())
                )
                ->count()
            : null;

        // Find the first pending request that this user can review.
        $firstAwaitingId = $actor->can('leave.approve')
            ? $reachable('leave.approve')
                ->where('status', LeaveRequest::PENDING)
                ->when(
                    $own !== null,
                    fn (Builder $q) => $q->where('employee_profile_id', '!=', $own->getKey())
                )
                ->orderBy('created_at')
                ->orderBy('id')
                ->value('id')
            : null;

        $today = $this->calendar->today();

        $awayToday = $reachable('leave.view')
            ->where('status', LeaveRequest::APPROVED)
            ->where('start_date', '<=', $today)
            ->where('end_date', '>=', $today)
            ->with([
                'employee:id,full_name,deleted_at',
                'type:id,name',
            ])
            ->orderBy('end_date')
            ->limit(20)
            ->get()
            ->map(fn (LeaveRequest $r) => [
                'id' => $r->id,
                'employee' => $r->employee->full_name,
                'type' => $r->type->name,
                'back' => $this->nextWorkingDayAfter($r->end_date),
            ])
            ->all();

        return Inertia::render('leave/index', [
            'today' => $today,
            'away_today' => $awayToday,
            'requests' => $requests,

            'filters' => [
                'status' => $status,
                'leave_type' => $typeId,
                'employee' => $employeeId,
                'unit' => $unitId,
                'year' => $year,
                'mine' => $mine,
            ],

            'balances' => [
                'employee' => $target === null
                    ? null
                    : [
                        'id' => $target->id,
                        'name' => $target->full_name,
                    ],
                'year' => $year,
                'items' => $target === null
                    ? []
                    : $this->balances->forEmployee($target, $year),
            ],

            'awaiting_decision' => $awaiting,
            'first_awaiting_id' => $firstAwaitingId,

            'options' => [
                'statuses' => self::STATUSES,

                'types' => LeaveType::query()
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn ($t) => [
                        'id' => $t->id,
                        'name' => $t->name,
                    ])
                    ->all(),

                'units' => OrganizationalUnit::query()
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn ($u) => [
                        'id' => $u->id,
                        'name' => $u->name,
                    ])
                    ->all(),

                'employees' => EmployeeProfile::query()
                    ->accessibleBy($actor, 'leave.view')
                    ->orderBy('full_name')
                    ->limit(500)
                    ->get(['id', 'employee_number', 'full_name'])
                    ->map(fn ($e) => [
                        'id' => $e->id,
                        'label' => "{$e->full_name} ({$e->employee_number})",
                    ])
                    ->all(),
            ],

            'can' => [
                'request' => $own !== null && $actor->can('leave.request'),
                'manageTypes' => $actor->can('leave.manage_types'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $actor = $request->user();
        $own = $actor->employeeProfile;
        $year = (int) $this->calendar->localNow()->year;
        $today = $this->calendar->today();

        $earliest = Carbon::parse($today)
            ->subDays((int) config('hr.leave.max_backdate_days', 7))
            ->toDateString();

        return Inertia::render('leave/create', [
            'employee' => $own === null
                ? null
                : [
                    'id' => $own->id,
                    'name' => $own->full_name,
                    'number' => $own->employee_number,
                    'unit' => $own->organizationalUnit?->name,
                ],

            'approver' => $own?->manager?->full_name,

            'holidays' => Holiday::query()
                ->where('date', '>=', $earliest)
                ->orderBy('date')
                ->get()
                ->map(fn (Holiday $holiday) => $holiday->date->toDateString())
                ->all(),

            'working_days' => array_map(
                'intval',
                (array) config('hr.working_days', [1, 2, 3, 4, 5])
            ),

            'types' => LeaveType::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (LeaveType $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'code' => $t->code,
                    'annual_days' => $t->annual_days,
                    'requires_approval' => $t->requires_approval,
                    'allows_half_day' => $t->allows_half_day,
                    'day_counting' => $t->day_counting,
                    'requires_document' => $t->requires_document,
                ])
                ->all(),

            'balances' => $own === null
                ? []
                : $this->balances->forEmployee($own, $year),

            'year' => $year,
            'today' => $today,
            'earliest_start' => $earliest,
            'attachment_max_kb' => (int) config('hr.leave.attachment_max_kb', 5120),
        ]);
    }

    public function store(SubmitLeaveRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $own = $actor->employeeProfile;

        if ($own === null) {
            return back()->withErrors([
                'access' => 'Your login is not linked to an active employee record, so leave cannot be requested. Ask HR to link it.',
            ]);
        }

        try {
            $leave = $this->leave->submit($own, $actor, $request->validated());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('leave.show', $leave)->with(
            'status',
            $leave->status === LeaveRequest::APPROVED
                ? 'Leave recorded. This type does not need approval.'
                : 'Leave request submitted. It is waiting for a decision.',
        );
    }

    public function show(Request $request, LeaveRequest $leaveRequest): Response
    {
        $actor = $request->user();

        $leaveRequest->load([
            'employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at',
            'employee.organizationalUnit:id,name',
            'employee.manager:id,full_name',
            'type',
            'requester:id,name',
            'reviewer:id,name',
            'events.actor:id,name',
        ]);

        $employee = $leaveRequest->employee;

        $balance = collect(
            $this->balances->forEmployee($employee, $leaveRequest->start_date->year)
        )->firstWhere('leave_type_id', $leaveRequest->leave_type_id);

        return Inertia::render('leave/show', [
            'leave' => [
                'id' => $leaveRequest->id,

                'employee' => [
                    'id' => $employee->id,
                    'name' => $employee->full_name,
                    'number' => $employee->employee_number,
                    'unit' => $employee->organizationalUnit?->name,
                    'archived' => $employee->trashed(),
                ],

                'type' => $leaveRequest->type->name,
                'day_counting' => $leaveRequest->type->day_counting,
                'start_date' => $leaveRequest->start_date->toDateString(),
                'end_date' => $leaveRequest->end_date->toDateString(),
                'actual_return_date' => $leaveRequest->actual_return_date?->toDateString(),
                'days' => $leaveRequest->days,
                'is_half_day' => $leaveRequest->is_half_day,
                'reason' => $leaveRequest->reason,
                'attachment_name' => $leaveRequest->attachment_original_name,
                'status' => $leaveRequest->status,
                'requested_by' => $leaveRequest->requester?->name,
                'reviewed_by' => $leaveRequest->reviewer?->name,
                'reviewed_at' => $leaveRequest->reviewed_at?->toIso8601String(),
                'review_comment' => $leaveRequest->review_comment,
                'created_at' => $leaveRequest->created_at?->toIso8601String(),
                'approver' => $employee->manager?->full_name,
            ],

            'balance' => $balance,

            'events' => $leaveRequest->events->map(fn ($e) => [
                'id' => $e->id,
                'action' => $e->action,
                'from_status' => $e->from_status,
                'to_status' => $e->to_status,
                'actor' => $e->actor?->name,
                'comment' => $e->comment,
                'at' => $e->created_at?->toIso8601String(),
            ])->all(),

            'can' => [
                'decide' => $actor->can('approve', $leaveRequest),
                'cancel' => $actor->can('cancel', $leaveRequest),
                'record_return' => $actor->can('recordReturn', $leaveRequest),
                'download_attachment' => $leaveRequest->hasAttachment()
                    && $actor->can('view', $leaveRequest),
            ],
        ]);
    }

    public function attachment(LeaveRequest $leaveRequest): StreamedResponse
    {
        if (
            ! $leaveRequest->hasAttachment()
            || ! Storage::disk('local')->exists($leaveRequest->attachment_path)
        ) {
            abort(404);
        }

        app(AuditAccessLogger::class)->downloaded(
            'leave.document_downloaded',
            $leaveRequest,
            request()->user(),
            [
                'filename' => $leaveRequest->attachment_original_name,
                'leave_request_id' => $leaveRequest->id,
            ]
        );

        return Storage::disk('local')->download(
            $leaveRequest->attachment_path,
            $leaveRequest->attachment_original_name ?? 'leave-document',
        );
    }

    public function approve(
        ReviewLeaveRequest $request,
        LeaveRequest $leaveRequest
    ): RedirectResponse {
        try {
            $this->leave->approve(
                $leaveRequest,
                $request->user(),
                $request->validated('comment')
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('leave.show', $leaveRequest)
            ->with('status', 'Leave request approved.');
    }

    public function reject(
        ReviewLeaveRequest $request,
        LeaveRequest $leaveRequest
    ): RedirectResponse {
        try {
            $this->leave->reject(
                $leaveRequest,
                $request->user(),
                (string) $request->validated('comment')
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('leave.show', $leaveRequest)
            ->with('status', 'Leave request rejected.');
    }

    public function cancel(
        Request $request,
        LeaveRequest $leaveRequest
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->leave->cancel(
                $leaveRequest,
                $request->user(),
                $data['reason'] ?? null
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('leave.show', $leaveRequest)
            ->with('status', 'Leave request cancelled.');
    }

    public function recordReturn(
        RecordLeaveReturnRequest $request,
        LeaveRequest $leaveRequest
    ): RedirectResponse {
        try {
            $this->leave->recordReturn(
                $leaveRequest,
                $request->user(),
                (string) $request->validated('return_date'),
                $request->validated('note'),
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('leave.show', $leaveRequest)
            ->with('status', 'Early return recorded. Unused leave days are back in the balance.');
    }

    private function nextWorkingDayAfter(Carbon $date): string
    {
        $cursor = $date->copy()->addDay();

        for (
            $guard = 0;
            $guard < 60 && ! $this->calendar->isWorkingDay($cursor);
            $guard++
        ) {
            $cursor = $cursor->copy()->addDay();
        }

        return $cursor->toDateString();
    }
}
