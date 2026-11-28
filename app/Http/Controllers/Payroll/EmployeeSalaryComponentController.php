<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Access\AccessController;
use App\Models\EmployeeProfile;
use App\Models\EmployeeSalary;
use App\Models\EmployeeSalaryComponent;
use App\Models\SalaryComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class EmployeeSalaryComponentController extends AccessController
{
    private const CALCULATION_TYPES = ['fixed', 'percentage'];

    private const CURRENCIES = ['ETB', 'USD', 'EUR', 'GBP', 'KES', 'AED'];

    public function index(Request $request): Response
    {
        $status = trim((string) $request->query('status', ''));

        $user = $request->user();

        $salaryProfiles = EmployeeSalary::query()
            ->with('employee:id,employee_number,full_name')
            ->whereHas('employee', fn (Builder $query) => $query->accessibleBy($user, 'payroll.manage_components'))
            ->where('status', 'active')
            ->orderByDesc('effective_from')
            ->get()
            ->map(fn (EmployeeSalary $salary): array => [
                'id' => $salary->id,
                'label' => ($salary->employee?->employee_number ?? 'N/A')
    . ' - '
    . ($salary->employee?->full_name ?? 'Employee unavailable')
    . ' - '
    . number_format((float) $salary->basic_salary, 2)
    . ' '
    . $salary->currency_code,
                'currency_code' => $salary->currency_code,
                'effective_from' => $salary->effective_from?->toDateString(),
                'effective_to' => $salary->effective_to?->toDateString(),
            ])
            ->values();

        $salaryComponents = SalaryComponent::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'code',
                'type',
                'calculation_type',
                'default_amount',
                'default_percentage',
                'currency_code',
                'is_taxable',
                'is_pensionable',
            ]);

        return Inertia::render('hr/payroll/employee-salary-components/index', [
            'salaryProfiles' => $salaryProfiles,
            'salaryComponents' => $salaryComponents,
            'filters' => ['status' => $status],
            'calculationTypes' => self::CALCULATION_TYPES,
            'currencies' => self::CURRENCIES,
            'can' => [
                'manage' => $request->user()->can('payroll.manage_components'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = EmployeeSalaryComponent::query()
            ->whereHas('employeeSalary.employee', fn (Builder $employeeQuery) => $employeeQuery->accessibleBy($user, 'payroll.view'))
            ->select('employee_salary_components.*')
            ->with([
                'employeeSalary.employee:id,employee_number,full_name',
                'salaryComponent:id,name,code,type',
            ])
            ->orderByDesc('effective_from');

        $status = trim((string) $request->query('status', ''));

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $canManage = $request->user()->can('payroll.manage_components');

        return DataTables::eloquent($query)
            ->filterColumn('employee', function (Builder $query, string $keyword): void {
                $query->whereHas('employeeSalary.employee', function (Builder $employeeQuery) use ($keyword): void {
                    $employeeQuery->where(function (Builder $searchQuery) use ($keyword): void {
                        $searchQuery
                            ->where('full_name', 'like', "%{$keyword}%")
                            ->orWhere('employee_number', 'like', "%{$keyword}%");
                    });
                });
            })
            ->filterColumn('component', function (Builder $query, string $keyword): void {
                $query->whereHas('salaryComponent', function (Builder $componentQuery) use ($keyword): void {
                    $componentQuery->where(function (Builder $searchQuery) use ($keyword): void {
                        $searchQuery
                            ->where('name', 'like', "%{$keyword}%")
                            ->orWhere('code', 'like', "%{$keyword}%");
                    });
                });
            })
            ->addColumn('employee', function (EmployeeSalaryComponent $assignment): string {
                $employee = $assignment->employeeSalary?->employee;

                if (! $employee) {
                    return 'Employee unavailable';
                }

                return '<div class="flex flex-col">'
                    . '<span class="font-medium text-foreground">'
                    . e($employee->full_name)
                    . '</span>'
                    . '<span class="text-xs text-muted-foreground">'
                    . e($employee->employee_number)
                    . '</span>'
                    . '</div>';
            })
            ->addColumn('component', function (EmployeeSalaryComponent $assignment): string {
                $component = $assignment->salaryComponent;

                if (! $component) {
                    return 'Component unavailable';
                }

                return '<div class="flex flex-col">'
                    . '<span class="font-medium text-foreground">'
                    . e($component->name)
                    . '</span>'
                    . '<span class="text-xs text-muted-foreground">'
                    . e($component->code)
                    . '</span>'
                    . '</div>';
            })
            ->editColumn(
                'calculation_type',
                fn (EmployeeSalaryComponent $assignment): string =>
                    ucfirst($assignment->calculation_type)
            )
            ->editColumn(
                'amount',
                fn (EmployeeSalaryComponent $assignment): string =>
                    number_format((float) $assignment->amount, 2)
            )
            ->editColumn(
                'percentage',
                fn (EmployeeSalaryComponent $assignment): string =>
                    $assignment->percentage !== null
                        ? number_format((float) $assignment->percentage, 2) . '%'
                        : '—'
            )
            ->editColumn(
                'effective_from',
                fn (EmployeeSalaryComponent $assignment): string =>
                    $assignment->effective_from?->format('Y-m-d') ?? '—'
            )
            ->editColumn(
                'effective_to',
                fn (EmployeeSalaryComponent $assignment): string =>
                    $assignment->effective_to?->format('Y-m-d') ?? '—'
            )
            ->editColumn(
                'is_active',
                fn (EmployeeSalaryComponent $assignment): string =>
                    $assignment->is_active ? 'Active' : 'Inactive'
            )
            ->addColumn('actions', function (EmployeeSalaryComponent $assignment) use ($canManage): string {
                if (! $canManage) {
return '<span class="text-muted-foreground">View only</span>';                }

                $attributes = [
                    'data-action' => 'employee-component-edit',
                    'data-id' => $assignment->id,
                    'data-employee-salary-id' => $assignment->employee_salary_id,
                    'data-salary-component-id' => $assignment->salary_component_id,
                    'data-calculation-type' => $assignment->calculation_type,
                    'data-amount' => $assignment->amount,
                    'data-percentage' => $assignment->percentage ?? '',
                    'data-currency-code' => $assignment->currency_code,
                    'data-effective-from' => $assignment->effective_from?->toDateString() ?? '',
                    'data-effective-to' => $assignment->effective_to?->toDateString() ?? '',
                    'data-is-active' => $assignment->is_active ? '1' : '0',
                    'data-notes' => $assignment->notes ?? '',
                ];

                $htmlAttributes = '';

                foreach ($attributes as $name => $value) {
                    $htmlAttributes .= ' ' . $name . '="' . e((string) $value) . '"';
                }

                $html = '<div class="flex items-center justify-end gap-1">';

                $html .= '<button type="button"' . $htmlAttributes
                    . ' title="Edit assignment" aria-label="Edit assignment"'
                    . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">';

                $html .= '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg>';
                $html .= '</button>';

                $html .= '<button type="button" data-action="employee-component-toggle" data-id="'
                    . $assignment->id
                    . '" data-active="' . ($assignment->is_active ? '1' : '0')
                    . '" title="' . ($assignment->is_active ? 'Deactivate' : 'Activate')
                    . ' assignment" aria-label="' . ($assignment->is_active ? 'Deactivate' : 'Activate')
                    . ' assignment" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">';

                $html .= '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.36 6.64a9 9 0 1 1-12.72 0"/><path d="M12 2v10"/></svg>';
                $html .= '</button></div>';

                return $html;
            })
            ->rawColumns(['employee', 'component', 'actions'])
            ->toJson();
    }

    
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_salary_id' => [
                'required',
                'integer',
                Rule::exists('employee_salaries', 'id'),
            ],

            'components' => ['required', 'array', 'min:1', 'max:50'],

            'components.*.salary_component_id' => [
                'required',
                'integer',
                Rule::exists('salary_components', 'id'),
            ],

            'components.*.calculation_type' => [
                'required',
                Rule::in(self::CALCULATION_TYPES),
            ],

            'components.*.amount' => [
                'nullable',
                'numeric',
                'min:0',
                'max:999999999999.99',
            ],

            'components.*.percentage' => [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
            ],

            'components.*.currency_code' => [
                'required',
                Rule::in(self::CURRENCIES),
            ],

            'components.*.effective_from' => [
                'required',
                'date',
            ],

            'components.*.effective_to' => [
                'nullable',
                'date',
            ],

            'components.*.is_active' => [
                'required',
                'boolean',
            ],

            'components.*.notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        $salaryId = (int) $data['employee_salary_id'];
        $salary = EmployeeSalary::query()->findOrFail($salaryId);
        $this->ensureSalaryProfileAccessible($request, $salary);

        if ($salary->status !== 'active') {
            throw ValidationException::withMessages([
                'employee_salary_id' => 'Select an active employee salary profile.',
            ]);
        }

        $seen = [];

        foreach ($data['components'] as $index => $componentData) {
            $componentId = (int) $componentData['salary_component_id'];
            $calculationType = $componentData['calculation_type'];
            $effectiveFrom = $componentData['effective_from'];
            $effectiveTo = $componentData['effective_to'] ?? null;

            if ($calculationType === 'fixed' && (
                ! isset($componentData['amount']) ||
                $componentData['amount'] === ''
            )) {
                throw ValidationException::withMessages([
                    "components.{$index}.amount" => 'Enter an amount for this fixed component.',
                ]);
            }

            if ($calculationType === 'percentage' && (
                ! isset($componentData['percentage']) ||
                $componentData['percentage'] === ''
            )) {
                throw ValidationException::withMessages([
                    "components.{$index}.percentage" => 'Enter a percentage for this component.',
                ]);
            }

            if ($effectiveTo !== null && $effectiveTo < $effectiveFrom) {
                throw ValidationException::withMessages([
                    "components.{$index}.effective_to" => 'The end date must be on or after the start date.',
                ]);
            }

            $this->validateSalaryProfile(
                $salary,
                $effectiveFrom,
                $effectiveTo,
                "components.{$index}.effective_from",
                "components.{$index}.effective_to"
            );

            $this->validateComponentCompatibility(
                $componentId,
                $calculationType,
                "components.{$index}.salary_component_id",
                "components.{$index}.calculation_type"
            );

            $duplicateKey = $componentId . '|' . $effectiveFrom;

            if (isset($seen[$duplicateKey])) {
                throw ValidationException::withMessages([
                    "components.{$index}.salary_component_id" =>
                        'You have selected this component more than once for the same effective date.',
                ]);
            }

            $seen[$duplicateKey] = true;

            $this->ensureNoDuplicateAssignment(
                $salaryId,
                $componentId,
                $effectiveFrom,
                null,
                "components.{$index}.salary_component_id"
            );
        }

        DB::transaction(function () use ($data, $salaryId): void {
            foreach ($data['components'] as $componentData) {
                $isPercentage = $componentData['calculation_type'] === 'percentage';

                EmployeeSalaryComponent::create([
                    'employee_salary_id' => $salaryId,
                    'salary_component_id' => $componentData['salary_component_id'],
                    'calculation_type' => $componentData['calculation_type'],
                    'amount' => $isPercentage
                        ? 0
                        : ($componentData['amount'] ?? 0),
                    'percentage' => $isPercentage
                        ? $componentData['percentage']
                        : null,
                    'currency_code' => $componentData['currency_code'],
                    'effective_from' => $componentData['effective_from'],
                    'effective_to' => $componentData['effective_to'] ?? null,
                    'is_active' => $componentData['is_active'],
                    'notes' => $componentData['notes'] ?? null,
                ]);
            }
        });

        $count = count($data['components']);

        return back()->with(
            'success',
            $count . ' employee salary component assignment(s) created successfully.'
        );
    }


    public function update(
        Request $request,
        EmployeeSalaryComponent $assignment
    ): RedirectResponse {
        $this->ensureSalaryProfileAccessible(
            $request,
            $assignment->employeeSalary()->firstOrFail()
        );
        $data = $this->validatedAssignmentData($request);

        $salary = EmployeeSalary::query()->findOrFail(
            (int) $data['employee_salary_id']
        );

        $this->ensureSalaryProfileAccessible($request, $salary);

        $this->validateSalaryProfile(
            $salary,
            $data['effective_from'],
            $data['effective_to'] ?? null
        );

        $this->validateComponentCompatibility(
            (int) $data['salary_component_id'],
            $data['calculation_type']
        );

        $this->ensureNoDuplicateAssignment(
            (int) $data['employee_salary_id'],
            (int) $data['salary_component_id'],
            $data['effective_from'],
            $assignment->id
        );

        $isPercentage = $data['calculation_type'] === 'percentage';

        $data['amount'] = $isPercentage ? 0 : ($data['amount'] ?? 0);
        $data['percentage'] = $isPercentage ? $data['percentage'] : null;

        $assignment->update($data);

        return back()->with(
            'success',
            'Employee salary component updated successfully.'
        );
    }

    public function toggle(Request $request, EmployeeSalaryComponent $assignment): RedirectResponse
    {
        $assignment->update([
            'is_active' => ! $assignment->is_active,
        ]);

        return back()->with(
            'success',
            $assignment->is_active
                ? 'Assignment activated successfully.'
                : 'Assignment deactivated successfully.'
        );
    }

    private function validatedAssignmentData(Request $request): array
    {
        return $request->validate([
            'employee_salary_id' => [
                'required',
                'integer',
                Rule::exists('employee_salaries', 'id'),
            ],

            'salary_component_id' => [
                'required',
                'integer',
                Rule::exists('salary_components', 'id'),
            ],

            'calculation_type' => [
                'required',
                Rule::in(self::CALCULATION_TYPES),
            ],

            'amount' => [
                'nullable',
                'numeric',
                'min:0',
                'max:999999999999.99',
                'required_if:calculation_type,fixed',
            ],

            'percentage' => [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
                'required_if:calculation_type,percentage',
            ],

            'currency_code' => [
                'required',
                Rule::in(self::CURRENCIES),
            ],

            'effective_from' => ['required', 'date'],

            'effective_to' => [
                'nullable',
                'date',
                'after_or_equal:effective_from',
            ],

            'is_active' => ['required', 'boolean'],

            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    private function validateSalaryProfile(
        EmployeeSalary $salary,
        string $effectiveFrom,
        ?string $effectiveTo,
        string $fromErrorKey = 'effective_from',
        string $toErrorKey = 'effective_to'
    ): void {
        if ($salary->status !== 'active') {
            throw ValidationException::withMessages([
                'employee_salary_id' => 'Select an active employee salary profile.',
            ]);
        }

        $salaryStart = $salary->effective_from->toDateString();
        $salaryEnd = $salary->effective_to?->toDateString();

        if (
            $effectiveFrom < $salaryStart ||
            ($salaryEnd !== null && $effectiveFrom > $salaryEnd)
        ) {
            throw ValidationException::withMessages([
                $fromErrorKey => 'The assignment must start within the salary profile effective period.',
            ]);
        }

        if (
            $effectiveTo !== null &&
            $salaryEnd !== null &&
            $effectiveTo > $salaryEnd
        ) {
            throw ValidationException::withMessages([
                $toErrorKey => 'The assignment cannot end after the salary profile ends.',
            ]);
        }
    }

    private function validateComponentCompatibility(
        int $componentId,
        string $calculationType,
        string $componentErrorKey = 'salary_component_id',
        string $calculationErrorKey = 'calculation_type'
    ): void {
        $component = SalaryComponent::query()->findOrFail($componentId);

        if (! $component->is_active) {
            throw ValidationException::withMessages([
                $componentErrorKey => 'The selected salary component is inactive.',
            ]);
        }

        if ($component->calculation_type !== $calculationType) {
            throw ValidationException::withMessages([
                $calculationErrorKey => 'The calculation type must match the selected salary component.',
            ]);
        }
    }

    private function ensureNoDuplicateAssignment(
        int $salaryId,
        int $componentId,
        string $effectiveFrom,
        ?int $ignoreId = null,
        string $errorKey = 'salary_component_id'
    ): void {
        $exists = EmployeeSalaryComponent::query()
            ->where('employee_salary_id', $salaryId)
            ->where('salary_component_id', $componentId)
            ->whereDate('effective_from', $effectiveFrom)
            ->when(
                $ignoreId !== null,
                fn (Builder $query) => $query->where('id', '!=', $ignoreId)
            )
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                $errorKey => 'This component is already assigned to this salary profile for the selected effective date.',
            ]);
        }
    }

    private function ensureSalaryProfileAccessible(Request $request, EmployeeSalary $salary): void
    {
        abort_unless(
            EmployeeProfile::query()
                ->accessibleBy($request->user(), 'payroll.manage_components')
                ->whereKey($salary->employee_profile_id)
                ->exists(),
            403
        );
    }}
