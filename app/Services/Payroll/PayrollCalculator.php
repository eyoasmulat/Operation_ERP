<?php

namespace App\Services\Payroll;

use App\Models\EmployeeSalary;
use App\Models\EmployeeSalaryComponent;
use App\Models\LeaveRequest;
use App\Models\PayrollCalculationBase;
use App\Models\SalaryComponent;
use App\Services\Leave\LeaveBalanceService;
use Illuminate\Support\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use RuntimeException;

class PayrollCalculator
{
    private EmployeeSalary $salary;

    private CarbonImmutable $periodDate;

    private Collection $assignments;

    private array $componentCache = [];

    private array $baseCache = [];

    private array $calculatingComponents = [];

    private array $calculatingBases = [];

    private string $currency;

    public function __construct(
        private readonly LeaveBalanceService $leaveBalanceService
    ) {}

    /**
     * Calculate the employee's salary for a given payroll date.
     *
     * Statutory tax and pension calculations are handled separately.
     */
    public function calculate(
        EmployeeSalary $salary,
        CarbonInterface|string|null $periodDate = null
    ): array {
        $this->reset();

        $this->salary = $salary;

        $this->periodDate = $periodDate
            ? CarbonImmutable::parse($periodDate)->startOfDay()
            : CarbonImmutable::today();

        $this->salary->loadMissing([
            'components.salaryComponent.calculationBase',
            'employee',
        ]);

        $this->validateSalaryProfile();

        $this->currency = strtoupper(
            (string) $this->salary->currency_code
        );

        if ($this->currency === '') {
            throw new InvalidArgumentException(
                'The employee salary profile has no currency.'
            );
        }

        $this->assignments = $this->salary
            ->components
            ->filter(fn (EmployeeSalaryComponent $assignment) =>
                $this->isAssignmentEffective($assignment)
            )
            ->values();

        $this->validateAssignments();

        $basicSalary = $this->money(
            $this->salary->basic_salary
        );

        $lines = [];

        $lines[] = [
            'source' => 'basic_salary',
            'salary_component_id' => null,
            'name' => 'Basic Salary',
            'code' => 'BASIC',
            'type' => 'earning',
            'calculation_type' => 'fixed',
            'calculation_base' => null,
            'percentage' => null,
            'amount' => $basicSalary,
            'currency_code' => $this->currency,
            'is_taxable' => true,
            'is_pensionable' => true,
        ];

        foreach ($this->assignments as $assignment) {
            $lines[] = $this->calculateAssignment($assignment);
        }

        // Approved unpaid leave deduction.
        $lwp = $this->calculateUnpaidLeaveDeduction($basicSalary);

        if ($lwp !== null) {
            $lines[] = $lwp;
        }

        $earnings = 0.0;
        $taxableEarnings = 0.0;
        $pensionableEarnings = 0.0;
        $deductions = 0.0;
        $employerContributions = 0.0;

        foreach ($lines as $line) {
            $amount = (float) $line['amount'];

            switch ($line['type']) {
                case 'earning':
                    $earnings += $amount;

                    if ($line['is_taxable']) {
                        $taxableEarnings += $amount;
                    }

                    if ($line['is_pensionable']) {
                        $pensionableEarnings += $amount;
                    }

                    break;

                case 'deduction':
                    $deductions += $amount;
                    break;

                case 'employer_contribution':
                    $employerContributions += $amount;
                    break;
            }
        }

        $grossSalary = $this->money($earnings);
        $taxableIncome = $this->money($taxableEarnings);
        $pensionableIncome = $this->money($pensionableEarnings);
        $totalDeductions = $this->money($deductions);

        $totalEmployerContributions = $this->money(
            $employerContributions
        );

        $netBeforeStatutory = $this->money(
            $grossSalary - $totalDeductions
        );

        return [
            'employee_profile_id' => $this->salary->employee_profile_id,
            'employee_salary_id' => $this->salary->id,
            'employee_name' => $this->salary->employee?->full_name,
            'employee_number' => $this->salary->employee?->employee_number,

            'period_date' => $this->periodDate->toDateString(),

            'currency_code' => $this->currency,

            'lines' => $lines,

            'totals' => [
                'basic_salary' => $basicSalary,
                'gross_salary' => $grossSalary,
                'taxable_income' => $taxableIncome,
                'pensionable_income' => $pensionableIncome,
                'total_deductions' => $totalDeductions,
                'unpaid_leave_days' => $lwp['days'] ?? 0,
                'unpaid_leave_deduction' => $lwp['amount'] ?? 0,
                'employer_contributions' => $totalEmployerContributions,
                'net_before_statutory' => $netBeforeStatutory,
            ],

            'calculation_status' => 'calculated',
        ];
    }

    /**
     * Calculate approved unpaid leave deductions for the payroll month.
     *
     * Daily rate = monthly basic salary / 30.
     */
    private function calculateUnpaidLeaveDeduction(
        float $basicSalary
    ): ?array {
        $monthStart = $this->periodDate
            ->startOfMonth()
            ->toDateString();

        $monthEnd = $this->periodDate
            ->endOfMonth()
            ->toDateString();

        $requests = LeaveRequest::query()
            ->where(
                'employee_profile_id',
                $this->salary->employee_profile_id
            )
            ->where('status', LeaveRequest::APPROVED)
            ->where('start_date', '<=', $monthEnd)
            ->where('end_date', '>=', $monthStart)
            ->whereHas('type', function ($query) {
                $query->where('is_paid', false);
            })
            ->with('type')
            ->orderBy('start_date')
            ->get();

        if ($requests->isEmpty()) {
            return null;
        }

        $totalDays = 0.0;
        $leaveDetails = [];

        foreach ($requests as $request) {
            $type = $request->type;

            if ($type === null || $type->is_paid) {
                continue;
            }

            $leaveStart = CarbonImmutable::parse(
                $request->start_date
            );

            $leaveEnd = CarbonImmutable::parse(
                $request->end_date
            );

            $from = $leaveStart->lt($this->periodDate->startOfMonth())
                ? $this->periodDate->startOfMonth()
                : $leaveStart;

            $to = $leaveEnd->gt($this->periodDate->endOfMonth())
                ? $this->periodDate->endOfMonth()
                : $leaveEnd;

            if ($from->gt($to)) {
                continue;
            }

            // A half-day request belongs to the month of its start date.
            if (
                $request->is_half_day
                && (
                    $leaveStart->lt($this->periodDate->startOfMonth())
                    || $leaveStart->gt($this->periodDate->endOfMonth())
                )
            ) {
                continue;
            }

            $days = $this->leaveBalanceService->daysFor(
                $type,
                Carbon::parse($from->toDateString()),
                Carbon::parse($to->toDateString()),
                (bool) $request->is_half_day
            );

            if ($days <= 0) {
                continue;
            }

            $totalDays += $days;

            $leaveDetails[] = [
                'leave_request_id' => $request->id,
                'leave_type_id' => $type->id,
                'leave_type' => $type->name,
                'leave_code' => $type->code,
                'start_date' => $from->toDateString(),
                'end_date' => $to->toDateString(),
                'days' => $days,
                'is_half_day' => (bool) $request->is_half_day,
            ];
        }

        $totalDays = round($totalDays, 2);

        if ($totalDays <= 0) {
            return null;
        }

        $dailyRate = round($basicSalary / 30, 6);

        $amount = $this->money(
            $totalDays * $dailyRate
        );

        if ($amount <= 0) {
            return null;
        }

        return [
            'source' => 'unpaid_leave',
            'salary_component_id' => null,
            'name' => 'Unpaid Leave Deduction',
            'code' => 'LWP',
            'type' => 'deduction',
            'calculation_type' => 'per_day',
            'calculation_base' => 'Monthly Basic Salary / 30',
            'percentage' => null,
            'days' => $totalDays,
            'daily_rate' => $dailyRate,
            'leave_details' => $leaveDetails,
            'amount' => $amount,
            'currency_code' => $this->currency,
            'is_taxable' => false,
            'is_pensionable' => false,
        ];
    }

    /**
     * Calculate a configured calculation base for statutory purposes.
     *
     * Reuses the existing payroll calculation when the salary profile
     * and payroll date are unchanged.
     */
    public function calculateBaseAmount(
        EmployeeSalary $salary,
        int $baseId,
        CarbonInterface|string|null $periodDate = null
    ): array {
        $requestedDate = $periodDate !== null
            ? CarbonImmutable::parse($periodDate)->startOfDay()
            : CarbonImmutable::today();

        $needsCalculation = !isset($this->salary)
            || !isset($this->periodDate)
            || $this->salary !== $salary
            || $this->periodDate->toDateString()
                !== $requestedDate->toDateString();

        if ($needsCalculation) {
            $this->calculate($salary, $requestedDate);
        }

        $base = PayrollCalculationBase::query()
            ->findOrFail($baseId);

        if (!$base->is_active) {
            throw new InvalidArgumentException(
                "The calculation base {$base->name} is inactive."
            );
        }

        if (!$this->isDateWithinRange(
            $base->effective_from,
            $base->effective_to
        )) {
            throw new InvalidArgumentException(
                "The calculation base {$base->name} is not effective for the selected payroll date."
            );
        }

        return $this->calculateBase($base);
    }

    private function reset(): void
    {
        $this->componentCache = [];
        $this->baseCache = [];
        $this->calculatingComponents = [];
        $this->calculatingBases = [];
        $this->assignments = collect();
    }

    private function validateSalaryProfile(): void
    {
        if ($this->salary->status !== 'active') {
            throw new InvalidArgumentException(
                'Only active employee salary profiles can be calculated.'
            );
        }

        if (!$this->isDateWithinRange(
            $this->salary->effective_from,
            $this->salary->effective_to
        )) {
            throw new InvalidArgumentException(
                'The employee salary profile is not effective for the selected payroll date.'
            );
        }

        if ((float) $this->salary->basic_salary < 0) {
            throw new InvalidArgumentException(
                'Basic salary cannot be negative.'
            );
        }
    }

    private function isAssignmentEffective(
        EmployeeSalaryComponent $assignment
    ): bool {
        return $assignment->is_active
            && $this->isDateWithinRange(
                $assignment->effective_from,
                $assignment->effective_to
            )
            && $assignment->salaryComponent !== null
            && $assignment->salaryComponent->is_active;
    }

    private function isDateWithinRange(
        mixed $from,
        mixed $to
    ): bool {
        if ($from === null && $to === null) {
            return true;
        }

        if ($from !== null) {
            $start = CarbonImmutable::parse($from)->startOfDay();

            if ($this->periodDate->lt($start)) {
                return false;
            }
        }

        if ($to !== null) {
            $end = CarbonImmutable::parse($to)->startOfDay();

            if ($this->periodDate->gt($end)) {
                return false;
            }
        }

        return true;
    }

    private function validateAssignments(): void
    {
        $duplicates = $this->assignments
            ->groupBy('salary_component_id')
            ->filter(fn (Collection $items) => $items->count() > 1);

        if ($duplicates->isNotEmpty()) {
            throw new InvalidArgumentException(
                'An employee has multiple effective assignments for the same salary component.'
            );
        }

        foreach ($this->assignments as $assignment) {
            $component = $assignment->salaryComponent;

            $assignmentCurrency = strtoupper(
                (string) (
                    $assignment->currency_code
                    ?: $component->currency_code
                    ?: $this->currency
                )
            );

            if ($assignmentCurrency !== $this->currency) {
                throw new InvalidArgumentException(
                    "Currency mismatch for salary component: {$component->name}."
                );
            }

            if (
                $assignment->calculation_type === 'fixed'
                && (float) $assignment->amount < 0
            ) {
                throw new InvalidArgumentException(
                    "The amount for {$component->name} cannot be negative."
                );
            }

            if (
                $assignment->calculation_type === 'percentage'
                && (
                    $assignment->percentage === null
                    || (float) $assignment->percentage < 0
                )
            ) {
                throw new InvalidArgumentException(
                    "A valid percentage is required for {$component->name}."
                );
            }

            if (!in_array(
                $assignment->calculation_type,
                ['fixed', 'percentage'],
                true
            )) {
                throw new InvalidArgumentException(
                    "Unsupported calculation type for {$component->name}."
                );
            }
        }
    }

    private function calculateAssignment(
        EmployeeSalaryComponent $assignment
    ): array {
        $component = $assignment->salaryComponent;

        $amount = 0.0;
        $baseAmount = null;
        $baseName = null;
        $percentage = null;

        if ($assignment->calculation_type === 'fixed') {
            $amount = $this->money($assignment->amount);
        }

        if ($assignment->calculation_type === 'percentage') {
            $percentage = (float) $assignment->percentage;

            $base = $this->calculateBaseForComponent($component);

            $baseAmount = $base['amount'];
            $baseName = $base['name'];

            $amount = $this->money(
                $baseAmount * ($percentage / 100)
            );
        }

        return [
            'source' => 'salary_component',
            'salary_component_id' => $component->id,
            'name' => $component->name,
            'code' => $component->code,
            'type' => $this->normalizeType($component->type),
            'calculation_type' => $assignment->calculation_type,
            'calculation_base' => $baseName,
            'base_amount' => $baseAmount,
            'percentage' => $percentage,
            'amount' => $amount,
            'currency_code' => $this->currency,
            'is_taxable' => (bool) $component->is_taxable,
            'is_pensionable' => (bool) $component->is_pensionable,
        ];
    }

    private function calculateBaseForComponent(
        SalaryComponent $component
    ): array {
        $base = $component->calculationBase;

        if (!$base || !$base->is_active) {
            throw new InvalidArgumentException(
                "The percentage component {$component->name} has no active calculation base."
            );
        }

        if (!$this->isDateWithinRange(
            $base->effective_from,
            $base->effective_to
        )) {
            throw new InvalidArgumentException(
                "The calculation base {$base->name} is not effective for the selected payroll date."
            );
        }

        return $this->calculateBase($base);
    }

    private function calculateBase(
        PayrollCalculationBase $base
    ): array {
        $baseId = (int) $base->id;

        if (isset($this->baseCache[$baseId])) {
            return $this->baseCache[$baseId];
        }

        if (isset($this->calculatingBases[$baseId])) {
            throw new RuntimeException(
                "Circular calculation-base dependency detected: {$base->name}."
            );
        }

        $this->calculatingBases[$baseId] = true;

        try {
            $definition = $base->definition ?? [];

            if (
                ($definition['type'] ?? null) !== 'formula'
                || !is_array($definition['tokens'] ?? null)
            ) {
                throw new InvalidArgumentException(
                    "The calculation base {$base->name} has an invalid formula definition."
                );
            }

            $tokens = $definition['tokens'];

            if (count($tokens) < 1 || count($tokens) % 2 === 0) {
                throw new InvalidArgumentException(
                    "The formula for {$base->name} is incomplete."
                );
            }

            $expression = [];

            foreach ($tokens as $index => $token) {
                if (!is_array($token)) {
                    throw new InvalidArgumentException(
                        "The formula for {$base->name} contains an invalid token."
                    );
                }

                if ($index % 2 === 0) {
                    if (($token['type'] ?? null) !== 'component') {
                        throw new InvalidArgumentException(
                            "The formula for {$base->name} must alternate components and operators."
                        );
                    }

                    $component = $this->resolveFormulaComponent($token);

                    $expression[] = $this->calculateComponentAmount(
                        $component
                    );
                } else {
                    if (
                        ($token['type'] ?? null) !== 'operator'
                        || !in_array(
                            $token['value'] ?? null,
                            ['+', '-', '*', '/'],
                            true
                        )
                    ) {
                        throw new InvalidArgumentException(
                            "The formula for {$base->name} contains an unsupported operator."
                        );
                    }

                    $expression[] = $token['value'];
                }
            }

            $amount = $this->evaluateExpression($expression);

            $result = [
                'id' => $base->id,
                'name' => $base->name,
                'amount' => $this->money($amount),
                'is_taxable' => (bool) $base->is_taxable,
                'is_pensionable' => (bool) $base->is_pensionable,
            ];

            $this->baseCache[$baseId] = $result;

            return $result;
        } finally {
            unset($this->calculatingBases[$baseId]);
        }
    }

    private function resolveFormulaComponent(
        array $token
    ): SalaryComponent {
        $componentId = $token['id'] ?? null;

        $componentCode = $token['code'] ?? null;

        $assignment = $this->assignments->first(
            function (EmployeeSalaryComponent $item) use (
                $componentId,
                $componentCode
            ) {
                $component = $item->salaryComponent;

                return (
                    $componentId !== null
                    && (int) $component->id === (int) $componentId
                ) || (
                    $componentCode !== null
                    && $component->code === $componentCode
                );
            }
        );

        if (!$assignment) {
            $identifier = $componentCode
                ?: $componentId
                ?: 'unknown';

            throw new InvalidArgumentException(
                "A calculation formula references a salary component that is not assigned to this employee: {$identifier}."
            );
        }

        return $assignment->salaryComponent;
    }

    private function calculateComponentAmount(
        SalaryComponent $component
    ): float {
        $componentId = (int) $component->id;

        if (isset($this->componentCache[$componentId])) {
            return $this->componentCache[$componentId];
        }

        if (isset($this->calculatingComponents[$componentId])) {
            throw new RuntimeException(
                "Circular salary component dependency detected: {$component->name}."
            );
        }

        $this->calculatingComponents[$componentId] = true;

        try {
            $assignment = $this->assignments->first(
                fn (EmployeeSalaryComponent $item) =>
                    (int) $item->salary_component_id === $componentId
            );

            if (!$assignment) {
                throw new InvalidArgumentException(
                    "The formula references an unassigned component: {$component->name}."
                );
            }

            if ($assignment->calculation_type === 'fixed') {
                $amount = $this->money($assignment->amount);
            } else {
                $base = $this->calculateBaseForComponent($component);

                $amount = $this->money(
                    $base['amount']
                    * ((float) $assignment->percentage / 100)
                );
            }

            $this->componentCache[$componentId] = $amount;

            return $amount;
        } finally {
            unset($this->calculatingComponents[$componentId]);
        }
    }

    private function evaluateExpression(array $expression): float
    {
        if (count($expression) === 1) {
            return (float) $expression[0];
        }

        $values = [];
        $operators = [];

        foreach ($expression as $item) {
            if (is_string($item)) {
                $operators[] = $item;
                continue;
            }

            $values[] = (float) $item;
        }

        $reducedValues = [];
        $reducedOperators = [];

        $current = array_shift($values);

        foreach ($operators as $index => $operator) {
            $next = $values[$index];

            if ($operator === '*') {
                $current *= $next;
            } elseif ($operator === '/') {
                if ($next == 0.0) {
                    throw new InvalidArgumentException(
                        'A calculation formula cannot divide by zero.'
                    );
                }

                $current /= $next;
            } else {
                $reducedValues[] = $current;
                $reducedOperators[] = $operator;
                $current = $next;
            }
        }

        $reducedValues[] = $current;

        $result = array_shift($reducedValues);

        foreach ($reducedOperators as $index => $operator) {
            $next = $reducedValues[$index];

            if ($operator === '+') {
                $result += $next;
            } elseif ($operator === '-') {
                $result -= $next;
            }
        }

        if (!is_finite($result)) {
            throw new InvalidArgumentException(
                'The formula produced an invalid numeric result.'
            );
        }

        return $result;
    }

    private function normalizeType(string $type): string
    {
        $normalized = strtolower(
            str_replace([' ', '-'], '_', trim($type))
        );

        return match ($normalized) {
            'earning', 'earnings' => 'earning',
            'deduction', 'deductions' => 'deduction',
            'employer_contribution',
            'employer_contributions' => 'employer_contribution',
            default => throw new InvalidArgumentException(
                "Unsupported salary component type: {$type}."
            ),
        };
    }

    private function money(mixed $amount): float
    {
        return round((float) $amount, 2);
    }
}
