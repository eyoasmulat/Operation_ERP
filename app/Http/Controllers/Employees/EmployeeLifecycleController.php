<?php

namespace App\Http\Controllers\Employees;

use App\Exceptions\LastAdministratorException;
use App\Http\Controllers\Access\AccessController;
use App\Models\EmployeeLifecycleCase;
use App\Models\EmployeeLifecycleStep;
use App\Models\EmployeeProfile;
use App\Services\Employees\EmployeeLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class EmployeeLifecycleController extends AccessController
{
    public function __construct(private readonly EmployeeLifecycleService $lifecycle) {}

    public function startOnboarding(Request $request, EmployeeProfile $employee): RedirectResponse
    {
        $data = $request->validate([
            'effective_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'template_id' => ['nullable', 'integer', 'exists:employee_lifecycle_templates,id'],
        ]);

        try {
            $this->lifecycle->startOnboarding($employee, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Onboarding started.');
    }

    public function startOffboarding(Request $request, EmployeeProfile $employee): RedirectResponse
    {
        $actor = $request->user();

        $data = $request->validate([
            'effective_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'template_id' => ['nullable', 'integer', 'exists:employee_lifecycle_templates,id'],
        ]);

        // The departure reason is restricted HR information.
        if (filled($data['reason'] ?? null)) {
            abort_unless($actor->can('viewDepartureReason', $employee), 403);
        }

        try {
            $this->lifecycle->startOffboarding($employee, $data, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Offboarding started. Nothing changes for the person until it is completed.');
    }

    public function addStep(Request $request, EmployeeProfile $employee, EmployeeLifecycleCase $lifecycleCase): RedirectResponse
    {
        $this->authorizeCase($request, $employee, $lifecycleCase);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'is_required' => ['nullable', 'boolean'],
        ]);

        try {
            $this->lifecycle->addStep($lifecycleCase, $data['title'], (bool) ($data['is_required'] ?? true), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back();
    }

    public function toggleStep(Request $request, EmployeeProfile $employee, EmployeeLifecycleCase $lifecycleCase, EmployeeLifecycleStep $step): RedirectResponse
    {
        $this->authorizeCase($request, $employee, $lifecycleCase);

        try {
            $this->lifecycle->toggleStep($step, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back();
    }

    public function removeStep(Request $request, EmployeeProfile $employee, EmployeeLifecycleCase $lifecycleCase, EmployeeLifecycleStep $step): RedirectResponse
    {
        $this->authorizeCase($request, $employee, $lifecycleCase);

        try {
            $this->lifecycle->removeStep($step, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back();
    }

    public function complete(Request $request, EmployeeProfile $employee, EmployeeLifecycleCase $lifecycleCase): RedirectResponse
    {
        $actor = $request->user();
        $this->authorizeCase($request, $employee, $lifecycleCase);

        if ($lifecycleCase->type === EmployeeLifecycleCase::OFFBOARDING && $employee->user_id !== null) {
            abort_unless($actor->can('accounts.deactivate'), 403);
        }

        try {
            $this->lifecycle->complete($lifecycleCase, $actor);
        } catch (LastAdministratorException $e) {
            return back()->withErrors(['access' => $e->getMessage()]);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', $lifecycleCase->type === EmployeeLifecycleCase::OFFBOARDING
            ? 'Offboarding completed. The login was deactivated; every record and its history was kept.'
            : 'Onboarding completed.');
    }

    public function cancel(Request $request, EmployeeProfile $employee, EmployeeLifecycleCase $lifecycleCase): RedirectResponse
    {
        $this->authorizeCase($request, $employee, $lifecycleCase);

        try {
            $this->lifecycle->cancel($lifecycleCase, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        $message = $lifecycleCase->type === EmployeeLifecycleCase::ONBOARDING
            ? 'Onboarding cancelled.'
            : 'Offboarding cancelled.';

        return back()->with('status', $message);
    }

    private function authorizeCase(Request $request, EmployeeProfile $employee, EmployeeLifecycleCase $case): void
    {
        $ability = $case->type === EmployeeLifecycleCase::ONBOARDING ? 'onboard' : 'offboard';

        abort_unless($request->user()->can($ability, $employee), 403);
    }
}
