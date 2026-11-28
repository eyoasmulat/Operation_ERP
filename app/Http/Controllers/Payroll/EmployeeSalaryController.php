<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Access\AccessController;
use App\Models\EmployeeProfile;
use App\Models\EmployeeSalary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class EmployeeSalaryController extends AccessController
{
    private const CURRENCIES = [
        'ETB',
        'USD',
        'EUR',
        'GBP',
        'KES',
        'AED',
    ];

    private const STATUSES = [
        'draft',
        'active',
        'inactive',
    ];

    /**
     * Display employee salary profiles.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $status = trim((string) $request->query('status', ''));

        // Only employees the user is authorized to manage
        // are available in the salary creation/edit selector.
        $employees = EmployeeProfile::query()
            ->accessibleBy($user, 'payroll.manage_salaries')
            ->orderBy('full_name')
            ->get([
                'id',
                'employee_number',
                'full_name',
            ])
            ->map(fn (EmployeeProfile $employee): array => [
                'id' => $employee->id,
                'label' => $employee->employee_number
                    . ' — '
                    . $employee->full_name,
            ])
            ->values();

        // Salary information is restricted by payroll.view.
        $accessibleEmployeeIds = $this->accessibleEmployeeIds(
            $request,
            'payroll.view'
        );

        $salariesQuery = EmployeeSalary::query()
            ->whereIn('employee_profile_id', $accessibleEmployeeIds)
            ->with([
                'employee:id,employee_number,full_name,job_title',
            ])
            ->orderByDesc('effective_from')
            ->orderByDesc('id');

        if (in_array($status, self::STATUSES, true)) {
            $salariesQuery->where('status', $status);
        }

        $salaries = $salariesQuery
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(
            'hr/payroll/employee-salaries/index',
            [
                'employees' => $employees,
                'salaries' => $salaries,
                'filters' => [
                    'status' => $status,
                ],
                'currencies' => self::CURRENCIES,
                'statuses' => self::STATUSES,
                'can' => [
                    'manage' => $user->can(
                        'payroll.manage_salaries'
                    ),
                ],
            ]
        );
    }

    /**
     * Return server-side Yajra DataTables data.
     */
    public function data(Request $request): JsonResponse
    {
        $user = $request->user();

        // Only return salary records belonging to employees
        // visible under the user's payroll.view data scope.
        $accessibleEmployeeIds = $this->accessibleEmployeeIds(
            $request,
            'payroll.view'
        );

        $query = EmployeeSalary::query()
            ->whereIn('employee_profile_id', $accessibleEmployeeIds)
            ->with([
                'employee:id,employee_number,full_name,job_title',
            ])
            ->select('employee_salaries.*')
            ->withExists([
                'employee as can_manage_salary' =>
                    fn (Builder $employeeQuery) => $employeeQuery
                        ->accessibleBy(
                            $user,
                            'payroll.manage_salaries'
                        ),
            ]);

        $status = trim((string) $request->query('status', ''));

        if (in_array($status, self::STATUSES, true)) {
            $query->where('employee_salaries.status', $status);
        }

        return DataTables::eloquent($query)
            ->filterColumn(
                'employee',
                function (Builder $query, string $keyword): void {
                    $query->whereHas(
                        'employee',
                        function (Builder $employeeQuery) use ($keyword): void {
                            $employeeQuery->where(
                                function (Builder $searchQuery) use ($keyword): void {
                                    $searchQuery
                                        ->where(
                                            'full_name',
                                            'like',
                                            "%{$keyword}%"
                                        )
                                        ->orWhere(
                                            'employee_number',
                                            'like',
                                            "%{$keyword}%"
                                        );
                                }
                            );
                        }
                    );
                }
            )
            ->addColumn(
                'employee',
                function (EmployeeSalary $salary): string {
                    $employee = $salary->employee;

                    if (! $employee) {
                        return 'Employee unavailable';
                    }

                    $name = e($employee->full_name);
                    $number = e($employee->employee_number);
                    $jobTitle = e($employee->job_title ?? '');

                    return '<div class="flex flex-col">'
                        . '<span class="font-medium text-foreground">'
                        . $name
                        . '</span>'
                        . '<span class="text-xs text-muted-foreground">'
                        . $number
                        . ($jobTitle !== '' ? ' · ' . $jobTitle : '')
                        . '</span>'
                        . '</div>';
                }
            )
            ->editColumn(
                'basic_salary',
                fn (EmployeeSalary $salary): string => number_format(
                    (float) $salary->basic_salary,
                    2
                )
            )
            ->editColumn(
                'effective_from',
                fn (EmployeeSalary $salary): string => $salary->effective_from
                    ? $salary->effective_from->format('Y-m-d')
                    : '—'
            )
            ->editColumn(
                'effective_to',
                fn (EmployeeSalary $salary): string => $salary->effective_to
                    ? $salary->effective_to->format('Y-m-d')
                    : '—'
            )
            ->addColumn(
                'actions',
                function (EmployeeSalary $salary): string {
                    // Do not show the edit action unless this particular
                    // employee is within the user's management scope.
                    if (! $salary->can_manage_salary) {
                        return '<span class="text-muted-foreground">—</span>';
                    }

                    $employee = $salary->employee;

                    $attributes = [
                        'data-action' => 'salary-edit',
                        'data-id' => $salary->id,
                        'data-employee-profile-id' => $salary->employee_profile_id,
                        'data-employee-label' => $employee
                            ? $employee->employee_number . ' — ' . $employee->full_name
                            : '',
                        'data-basic-salary' => $salary->basic_salary,
                        'data-currency-code' => $salary->currency_code,
                        'data-effective-from' => $salary->effective_from?->toDateString() ?? '',
                        'data-effective-to' => $salary->effective_to?->toDateString() ?? '',
                        'data-status' => $salary->status,
                        'data-notes' => $salary->notes ?? '',
                    ];

                    $htmlAttributes = '';

                    foreach ($attributes as $name => $value) {
                        $htmlAttributes .= ' '
                            . $name
                            . '="'
                            . e((string) $value)
                            . '"';
                    }

                    return '<div class="flex items-center justify-end gap-1">'
                        . '<button type="button"'
                        . $htmlAttributes
                        . ' title="Edit salary"'
                        . ' aria-label="Edit salary"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md'
                        . ' text-muted-foreground transition-colors hover:bg-accent'
                        . ' hover:text-accent-foreground focus-visible:outline-none'
                        . ' focus-visible:ring-2 focus-visible:ring-ring">'
                        . '<svg xmlns="http://www.w3.org/2000/svg"'
                        . ' width="16" height="16" viewBox="0 0 24 24"'
                        . ' fill="none" stroke="currentColor" stroke-width="2"'
                        . ' stroke-linecap="round" stroke-linejoin="round"'
                        . ' aria-hidden="true">'
                        . '<path d="M12 20h9"/>'
                        . '<path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/>'
                        . '</svg>'
                        . '</button>'
                        . '</div>';
                }
            )
            ->rawColumns([
                'employee',
                'actions',
            ])
            ->toJson();
    }

    /**
     * Store a new employee salary profile.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedSalaryData($request);

        $this->ensureEmployeeAccessible(
            $request,
            (int) $data['employee_profile_id']
        );

        if ($data['status'] === 'active') {
            $this->ensureNoActiveOverlap(
                (int) $data['employee_profile_id'],
                $data['effective_from'],
                $data['effective_to'] ?? null
            );
        }

        EmployeeSalary::create($data);

        return back()->with(
            'success',
            'Employee salary profile created successfully.'
        );
    }

    /**
     * Update an existing employee salary profile.
     */
    public function update(
        Request $request,
        EmployeeSalary $salary
    ): RedirectResponse {
        // Verify access to the existing salary's employee first.
        $this->ensureEmployeeAccessible(
            $request,
            (int) $salary->employee_profile_id
        );

        $data = $this->validatedSalaryData($request);

        // Also verify access to the employee if the salary
        // is being reassigned to a different employee.
        $this->ensureEmployeeAccessible(
            $request,
            (int) $data['employee_profile_id']
        );

        if ($data['status'] === 'active') {
            $this->ensureNoActiveOverlap(
                (int) $data['employee_profile_id'],
                $data['effective_from'],
                $data['effective_to'] ?? null,
                $salary->id
            );
        }

        $salary->update($data);

        return back()->with(
            'success',
            'Employee salary profile updated successfully.'
        );
    }

    /**
     * Validate salary profile fields.
     */
    private function validatedSalaryData(Request $request): array
    {
        return $request->validate([
            'employee_profile_id' => [
                'required',
                'integer',
                'exists:employee_profiles,id',
            ],
            'basic_salary' => [
                'required',
                'numeric',
                'gt:0',
                'max:999999999999.99',
            ],
            'currency_code' => [
                'required',
                Rule::in(self::CURRENCIES),
            ],
            'effective_from' => [
                'required',
                'date',
            ],
            'effective_to' => [
                'nullable',
                'date',
                'after_or_equal:effective_from',
            ],
            'status' => [
                'required',
                Rule::in(self::STATUSES),
            ],
            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);
    }

    /**
     * Return employee IDs visible under a specific permission's data scope.
     */
    private function accessibleEmployeeIds(
        Request $request,
        string $permission
    ): Builder {
        return EmployeeProfile::query()
            ->accessibleBy($request->user(), $permission)
            ->select('id');
    }

    /**
     * Ensure the employee is within the user's salary-management scope.
     */
    private function ensureEmployeeAccessible(
        Request $request,
        int $employeeId
    ): void {
        $accessible = EmployeeProfile::query()
            ->accessibleBy(
                $request->user(),
                'payroll.manage_salaries'
            )
            ->whereKey($employeeId)
            ->exists();

        abort_unless(
            $accessible,
            403,
            'You cannot manage salary information for this employee.'
        );
    }

    /**
     * Prevent overlapping active salary periods for the same employee.
     */
    private function ensureNoActiveOverlap(
        int $employeeId,
        string $effectiveFrom,
        ?string $effectiveTo,
        ?int $ignoreId = null
    ): void {
        $overlap = EmployeeSalary::query()
            ->where('employee_profile_id', $employeeId)
            ->where('status', 'active')
            ->when(
                $ignoreId !== null,
                fn (Builder $query) => $query->where('id', '!=', $ignoreId)
            )
            ->whereDate(
                'effective_from',
                '<=',
                $effectiveTo ?? '9999-12-31'
            )
            ->where(
                function (Builder $query) use ($effectiveFrom): void {
                    $query->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $effectiveFrom);
                }
            )
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'effective_from' => 'This employee already has an active salary profile covering the selected dates.',
            ]);
        }
    }
}
