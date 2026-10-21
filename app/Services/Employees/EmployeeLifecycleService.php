<?php

namespace App\Services\Employees;

use App\Models\EmployeeLifecycleCase;
use App\Models\EmployeeLifecycleEvent;
use App\Models\EmployeeLifecycleStep;
use App\Models\EmployeeLifecycleTemplate;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Audit\AuditTrail;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Onboarding and offboarding of one employee record.
 *
 * A case (open, completed or cancelled) starts from an optional checklist template; HR may then
 * add or adjust steps. Required steps must be done before completion; optional steps may remain
 * open and stay visible on the record. Nothing here deletes employee data. Offboarding ends the
 * login through AccountService (sessions killed, last-administrator guard honoured).
 *
 * Callers authorize the acting user.
 */
final class EmployeeLifecycleService
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array{effective_date?: ?string, notes?: ?string, template_id?: ?int}  $data
     */
    public function startOnboarding(EmployeeProfile $employee, array $data, ?User $actor = null): EmployeeLifecycleCase
    {
        return $this->start($employee, EmployeeLifecycleCase::ONBOARDING, $data, $actor);
    }

    /**
     * @param  array{effective_date: string, reason?: ?string, notes?: ?string, template_id?: ?int}  $data
     */
    public function startOffboarding(EmployeeProfile $employee, array $data, ?User $actor = null): EmployeeLifecycleCase
    {
        return $this->start($employee, EmployeeLifecycleCase::OFFBOARDING, $data, $actor);
    }

    public function addStep(EmployeeLifecycleCase $case, string $title, bool $required, ?User $actor = null): EmployeeLifecycleStep
    {
        $this->assertOpen($case);

        return DB::transaction(function () use ($case, $title, $required, $actor): EmployeeLifecycleStep {
            $step = $case->steps()->create(['title' => trim($title), 'is_required' => $required]);

            $this->logEvent($case->employee_profile_id, 'lifecycle.step_added', $actor, ['type' => $case->type, 'title' => $step->title], $case);

            return $step;
        });
    }

    public function toggleStep(EmployeeLifecycleStep $step, ?User $actor = null): EmployeeLifecycleStep
    {
        $case = $step->lifecycleCase;
        $this->assertOpen($case);

        return DB::transaction(function () use ($step, $case, $actor): EmployeeLifecycleStep {
            $done = $step->completed_at === null;
            $step->forceFill([
                'completed_at' => $done ? now() : null,
                'completed_by' => $done ? $actor?->getKey() : null,
            ])->save();

            $this->logEvent($case->employee_profile_id, $done ? 'lifecycle.step_completed' : 'lifecycle.step_reopened', $actor, ['type' => $case->type, 'title' => $step->title], $case);

            return $step;
        });
    }

    public function removeStep(EmployeeLifecycleStep $step, ?User $actor = null): void
    {
        $case = $step->lifecycleCase;
        $this->assertOpen($case);

        if ($step->completed_at !== null) {
            throw new InvalidArgumentException('A completed step is part of the record and cannot be removed. Reopen it first.');
        }

        DB::transaction(function () use ($step, $case, $actor): void {
            $step->delete();

            $this->logEvent($case->employee_profile_id, 'lifecycle.step_removed', $actor, ['type' => $case->type, 'title' => $step->title], $case);
        });
    }

    public function cancel(EmployeeLifecycleCase $case, ?User $actor = null): EmployeeLifecycleCase
    {
        $this->assertOpen($case);

        return DB::transaction(function () use ($case, $actor): EmployeeLifecycleCase {
            $case->forceFill(['status' => EmployeeLifecycleCase::CANCELLED, 'completed_at' => now(), 'completed_by' => $actor?->getKey()])->save();

            // Cancelling onboarding leaves employment_status as onboarding until they restart
            // or an editor changes it — the open checklist is what closes, not the hire path.

            $this->logEvent($case->employee_profile_id, 'lifecycle.cancelled', $actor, ['type' => $case->type], $case);

            return $case;
        });
    }

    /**
     * Finish the process. Onboarding makes the person active; offboarding ends employment and
     * deactivates the login, in one transaction (if the login cannot be deactivated, for example it
     * is the last administrator, nothing changes).
     */
    public function complete(EmployeeLifecycleCase $case, ?User $actor = null): EmployeeLifecycleCase
    {
        return DB::transaction(function () use ($case, $actor): EmployeeLifecycleCase {
            $case = EmployeeLifecycleCase::query()->lockForUpdate()->findOrFail($case->getKey());
            $this->assertOpen($case);

            $employee = EmployeeProfile::withTrashed()->lockForUpdate()->findOrFail($case->employee_profile_id);
            $this->assertEditable($employee);

            $outstanding = $case->steps()->where('is_required', true)->whereNull('completed_at')->count();
            if ($outstanding > 0) {
                throw new DomainException("{$outstanding} required step(s) are still outstanding.");
            }

            $case->type === EmployeeLifecycleCase::ONBOARDING
                ? $this->applyOnboarding($case, $employee)
                : $this->applyOffboarding($case, $employee, $actor);

            $case->forceFill(['status' => EmployeeLifecycleCase::COMPLETED, 'completed_at' => now(), 'completed_by' => $actor?->getKey()])->save();

            $this->logEvent($employee->getKey(), 'lifecycle.completed', $actor, ['type' => $case->type], $case);

            return $case;
        });
    }

    /**
     * Append to the HR history and report to the central audit trail (a no-op until that module exists).
     * Never put sensitive values (departure reason, documents' contents) in $details.
     *
     * @param  array<string, mixed>  $details
     */
    public function logEvent(int $employeeId, string $action, ?User $actor, array $details = [], ?EmployeeLifecycleCase $case = null): void
    {
        EmployeeLifecycleEvent::query()->create([
            'employee_profile_id' => $employeeId,
            'employee_lifecycle_case_id' => $case?->getKey(),
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'details' => $details === [] ? null : $details,
        ]);

        $employee = EmployeeProfile::withTrashed()->find($employeeId);

        if ($employee !== null) {
            $this->audit->record($action, $employee, null, $details === [] ? null : $details, null, $actor);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function start(EmployeeProfile $employee, string $type, array $data, ?User $actor): EmployeeLifecycleCase
    {
        return DB::transaction(function () use ($employee, $type, $data, $actor): EmployeeLifecycleCase {
            $locked = EmployeeProfile::withTrashed()->lockForUpdate()->findOrFail($employee->getKey());
            $this->assertEditable($locked);

            if ($locked->lifecycleCases()->where('type', $type)->where('status', EmployeeLifecycleCase::OPEN)->exists()) {
                throw new DomainException("An {$type} is already in progress for this person.");
            }

            if ($type === EmployeeLifecycleCase::OFFBOARDING && $locked->employment_status === 'terminated') {
                throw new DomainException('This person has already left.');
            }

            if ($type === EmployeeLifecycleCase::ONBOARDING) {
                $this->assertAssignmentReady($locked);
            }

            $template = $this->resolveTemplate($type, $data['template_id'] ?? null);

            $case = $locked->lifecycleCases()->create([
                'employee_lifecycle_template_id' => $template?->getKey(),
                'type' => $type,
                'status' => EmployeeLifecycleCase::OPEN,
                'effective_date' => ($data['effective_date'] ?? null) ?: null,
                'reason' => $type === EmployeeLifecycleCase::OFFBOARDING ? (($data['reason'] ?? null) ?: null) : null,
                'notes' => ($data['notes'] ?? null) ?: null,
                'started_by' => $actor?->getKey(),
            ]);

            if ($template !== null) {
                foreach ($template->steps as $step) {
                    $case->steps()->create([
                        'title' => $step->title,
                        'is_required' => $step->is_required,
                    ]);
                }
            }

            if ($type === EmployeeLifecycleCase::ONBOARDING) {
                $locked->forceFill(['employment_status' => 'onboarding'])->save();
            }

            $this->logEvent($locked->getKey(), 'lifecycle.started', $actor, [
                'type' => $type,
                'template_id' => $template?->getKey(),
                'template_code' => $template?->code,
                'effective_date' => $case->effective_date?->toDateString(),
            ], $case);

            return $case;
        });
    }

    private function resolveTemplate(string $type, mixed $templateId): ?EmployeeLifecycleTemplate
    {
        // Empty means a blank checklist. The UI may pre-select the default template;
        // the server never silently substitutes one.
        if ($templateId === null || $templateId === '' || (int) $templateId === 0) {
            return null;
        }

        $template = EmployeeLifecycleTemplate::query()
            ->with('steps')
            ->find((int) $templateId);

        if ($template === null || ! $template->is_active || $template->type !== $type) {
            throw new DomainException('Choose an active checklist template for this process, or leave it blank to start empty.');
        }

        return $template;
    }

    private function applyOnboarding(EmployeeLifecycleCase $case, EmployeeProfile $employee): void
    {
        $this->assertAssignmentReady($employee);

        $employee->forceFill([
            'employment_status' => 'active',
            'start_date' => $case->effective_date ?? $employee->start_date,
        ])->save();
    }

    private function assertAssignmentReady(EmployeeProfile $employee): void
    {
        if ($employee->organizational_unit_id === null || trim((string) $employee->job_title) === '') {
            throw new DomainException('Assign the person to an organizational unit and give them a job title before starting or completing onboarding.');
        }
    }

    private function applyOffboarding(EmployeeLifecycleCase $case, EmployeeProfile $employee, ?User $actor): void
    {
        $today = now((string) config('hr.timezone', config('app.timezone')))->toDateString();

        if ($case->effective_date === null) {
            throw new DomainException('Set the last working day before completing offboarding.');
        }

        if ($case->effective_date->toDateString() > $today) {
            throw new DomainException('The last working day is still in the future. Complete offboarding on or after that day.');
        }

        $stillReporting = EmployeeProfile::query()
            ->where('reporting_manager_id', $employee->getKey())
            ->where('employment_status', '!=', 'terminated')
            ->count();

        if ($stillReporting > 0) {
            throw new DomainException("{$stillReporting} active employee(s) still report to this person. Give them a new manager first.");
        }

        $employee->forceFill(['employment_status' => 'terminated', 'end_date' => $case->effective_date])->save();

        $user = $employee->user;

        if ($user !== null && ! $user->isDeactivated()) {
            $this->accounts->deactivate($user, $actor);
        }
    }

    private function assertOpen(EmployeeLifecycleCase $case): void
    {
        if (! $case->isOpen()) {
            throw new DomainException('This process is already closed.');
        }
    }

    private function assertEditable(EmployeeProfile $employee): void
    {
        if ($employee->trashed()) {
            throw new InvalidArgumentException('This employee record is archived. Restore it first.');
        }
    }
}
