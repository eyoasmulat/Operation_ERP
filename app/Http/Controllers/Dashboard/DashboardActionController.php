<?php

namespace App\Http\Controllers\Dashboard;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\ProcurementRequisition;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Services\Leave\LeaveService;
use App\Services\Procurement\ProcurementRequisitionService;
use App\Services\WeeklyPlans\WeeklyPlanService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class DashboardActionController extends Controller
{
    public function __construct(
        private readonly WeeklyPlanService $weeklyPlans,
        private readonly LeaveService $leave,
        private readonly ProcurementRequisitionService $requisitions,
        private readonly AccessResolver $access,
    ) {}

    public function approveWeeklyPlan(Request $request, WeeklyPlan $weeklyPlan): RedirectResponse
    {
        Gate::authorize('approvePlan', $weeklyPlan);
        abort_if(
            (int) $weeklyPlan->owner_user_id === (int) $request->user()->getKey(),
            403,
            'You cannot approve your own weekly plan.',
        );

        try {
            $this->weeklyPlans->approvePlan($weeklyPlan, $request->user());
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['dashboard_action' => $e->getMessage()]);
        }

        return back()->with('success', "Weekly plan {$weeklyPlan->plan_number} approved.");
    }

    public function approveCommitment(Request $request, WeeklyCommitment $commitment): RedirectResponse
    {
        $plan = $commitment->plan;
        abort_if($plan === null, 404);

        Gate::authorize('reviewCommitment', $plan);
        abort_if(
            (int) $commitment->assignee_user_id === (int) $request->user()->getKey(),
            403,
            'You cannot approve your own commitment.',
        );

        try {
            $this->weeklyPlans->approveCommitment($commitment, [], $request->user());
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['dashboard_action' => $e->getMessage()]);
        }

        return back()->with('success', 'Commitment approved.');
    }

    public function approveLeave(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        Gate::authorize('approve', $leaveRequest);

        try {
            $this->leave->approve($leaveRequest, $request->user(), null);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['dashboard_action' => $e->getMessage()]);
        }

        return back()->with('success', 'Leave request approved.');
    }

    public function approveRequisition(Request $request, ProcurementRequisition $requisition): RedirectResponse
    {
        Gate::authorize('approve', $requisition);

        $reach = $this->access->reach($request->user(), 'procurement_requisitions.approve');
        abort_if($reach->isDenied() || ! $reach->capable, 403);
        if (! $reach->unrestricted) {
            $allowedUnits = array_values(array_diff($reach->unitIds, $reach->excludedUnitIds));
            abort_unless(
                $requisition->organizational_unit_id !== null
                    && in_array((int) $requisition->organizational_unit_id, $allowedUnits, true),
                403,
            );
        }

        try {
            $this->requisitions->approve($requisition, $request->user());
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['dashboard_action' => $e->getMessage()]);
        }

        return back()->with('success', "Requisition {$requisition->requisition_number} approved.");
    }
}
