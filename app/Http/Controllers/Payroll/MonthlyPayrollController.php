<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Access\AccessController;
use App\Models\EmployeeSalary;
use App\Models\PayrollSavedRecord;
use App\Services\Payroll\PayrollStatutoryCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

class MonthlyPayrollController extends AccessController
{
    public function index(Request $request): Response
    {
        return Inertia::render('hr/payroll/monthly/index', [
            'month' => $request->query('month', now()->format('Y-m')),
            'countryCode' => 'ET',
            'preview' => session('monthly_payroll_preview'),
        ]);
    }

    /**
     * Calculate payroll for all eligible employees without saving.
     */
    public function calculate(
        Request $request,
        PayrollStatutoryCalculator $calculator
    ): RedirectResponse {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'country_code' => [
                'required',
                'string',
                'size:2',
                'regex:/^[A-Za-z]{2}$/',
            ],
        ]);

        $month = $data['month'];
        $countryCode = strtoupper($data['country_code']);

        $periodDate = Carbon::createFromFormat('Y-m', $month)
            ->endOfMonth()
            ->toDateString();

        $batch = $this->calculateBatch(
            $periodDate,
            $month,
            $countryCode,
            $calculator
        );

        $preview = [
            'month' => $month,
            'period_date' => $periodDate,
            'country_code' => $countryCode,
            'rows' => $batch['rows'],
            'errors' => $batch['errors'],
            'skipped' => $batch['skipped'],
            'eligible_count' => count($batch['rows']),
            'error_count' => count($batch['errors']),
            'skipped_count' => count($batch['skipped']),
        ];

        $request->session()->flash('monthly_payroll_preview', $preview);

        return redirect()->route('hr.payroll.monthly.index', [
            'month' => $month,
        ]);
    }

    /**
     * Recalculate and save eligible payroll records as drafts.
     */
    public function save(
        Request $request,
        PayrollStatutoryCalculator $calculator
    ): RedirectResponse {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'country_code' => [
                'required',
                'string',
                'size:2',
                'regex:/^[A-Za-z]{2}$/',
            ],
        ]);

        $month = $data['month'];
        $countryCode = strtoupper($data['country_code']);

        $periodDate = Carbon::createFromFormat('Y-m', $month)
            ->endOfMonth()
            ->toDateString();

        $batch = $this->calculateBatch(
            $periodDate,
            $month,
            $countryCode,
            $calculator
        );

        if (count($batch['rows']) === 0) {
            return redirect()
                ->route('hr.payroll.monthly.index', ['month' => $month])
                ->with(
                    'error',
                    'No eligible payroll records are available to save.'
                );
        }

        $savedCount = 0;

        DB::transaction(function () use (
            $batch,
            $periodDate,
            $month,
            $countryCode,
            &$savedCount
        ): void {
            foreach ($batch['rows'] as $row) {
                // Recheck uniqueness inside the transaction.
                $alreadySaved = PayrollSavedRecord::query()
                    ->where(
                        'employee_profile_id',
                        $row['employee_profile_id']
                    )
                    ->where('period_month', $month)
                    ->exists();

                if ($alreadySaved) {
                    continue;
                }

                $result = $row['result'];
                $totals = $result['totals'];

                PayrollSavedRecord::create([
                    'employee_salary_id' => $row['employee_salary_id'],
                    'employee_profile_id' => $row['employee_profile_id'],

                    'period_date' => $periodDate,
                    'period_month' => $month,
                    'country_code' => $countryCode,
                    'currency_code' => $result['currency_code'],

                    'employee_number' => $result['employee_number']
                        ?? $row['employee_number'],

                    'employee_name' => $result['employee_name']
                        ?? $row['employee_name']
                        ?? 'Employee unavailable',

                    'basic_salary' => $totals['basic_salary'],
                    'gross_salary' => $totals['gross_salary'],
                    'taxable_income' => $totals['taxable_income'],
                    'pensionable_income' => $totals['pensionable_income'],

                    'income_tax' => $totals['income_tax'],
                    'employee_pension' => $totals['employee_pension'],
                    'employer_pension' => $totals['employer_pension'],

                    'other_deductions' => max(
                        0,
                        (float) $totals['total_deductions']
                            - (float) $totals['statutory_deductions']
                    ),

                    'statutory_deductions' =>
                        $totals['statutory_deductions'],

                    'total_deductions' => $totals['total_deductions'],
                    'net_before_statutory' =>
                        $totals['net_before_statutory'],
                    'net_salary' => $totals['net_salary'],
                    'total_employer_cost' =>
                        $totals['total_employer_cost'],

                    'calculation_data' => $result,

                    'status' => 'draft',
                    'calculation_status' =>
                        $result['calculation_status'] ?? 'calculated',

                    'saved_by' => auth()->id(),
                    'saved_at' => now(),
                ]);

                $savedCount++;
            }
        });

        $request->session()->forget('monthly_payroll_preview');

        return redirect()
            ->route('hr.payroll.monthly.index', ['month' => $month])
            ->with(
                'success',
                "{$savedCount} payroll record(s) successfully saved as drafts."
            );
    }

    /**
     * Calculate eligible salaries and collect exceptions.
     */
    private function calculateBatch(
        string $periodDate,
        string $month,
        string $countryCode,
        PayrollStatutoryCalculator $calculator
    ): array {
        $salaries = EmployeeSalary::query()
            ->with('employee:id,employee_number,full_name,job_title')
            ->where('status', 'active')
            ->where(function ($query) use ($periodDate): void {
                $query->whereNull('effective_from')
                    ->orWhereDate('effective_from', '<=', $periodDate);
            })
            ->where(function ($query) use ($periodDate): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $periodDate);
            })
            ->orderBy('employee_profile_id')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();

        $existingEmployeeIds = PayrollSavedRecord::query()
            ->where('period_month', $month)
            ->pluck('employee_profile_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $rows = [];
        $errors = [];
        $skipped = [];

        $groups = $salaries->groupBy('employee_profile_id');

        foreach ($groups as $employeeProfileId => $employeeSalaries) {
            $employee = $employeeSalaries->first()->employee;

            $employeeName = $employee?->full_name
                ?? 'Employee unavailable';

            $employeeNumber = $employee?->employee_number;

            if (in_array(
                (int) $employeeProfileId,
                $existingEmployeeIds,
                true
            )) {
                $skipped[] = [
                    'employee_profile_id' => (int) $employeeProfileId,
                    'employee_number' => $employeeNumber,
                    'employee_name' => $employeeName,
                    'reason' => 'Payroll already saved for this month.',
                ];

                continue;
            }

            if ($employeeSalaries->count() > 1) {
                $errors[] = [
                    'employee_profile_id' => (int) $employeeProfileId,
                    'employee_number' => $employeeNumber,
                    'employee_name' => $employeeName,
                    'reason' =>
                        'Multiple active salary profiles are effective on the payroll date.',
                ];

                continue;
            }

            /** @var EmployeeSalary $salary */
            $salary = $employeeSalaries->first();

            try {
                $result = $calculator->calculate(
                    $salary,
                    $periodDate,
                    $countryCode
                );

                $rows[] = [
                    'employee_salary_id' => $salary->id,
                    'employee_profile_id' => $salary->employee_profile_id,
                    'employee_number' => $employeeNumber,
                    'employee_name' => $employeeName,
                    'currency_code' => $result['currency_code'],
                    'result' => $result,
                ];
            } catch (InvalidArgumentException | RuntimeException $exception) {
                $errors[] = [
                    'employee_profile_id' => (int) $employeeProfileId,
                    'employee_number' => $employeeNumber,
                    'employee_name' => $employeeName,
                    'reason' => $exception->getMessage(),
                ];
            }
        }

        return [
            'rows' => $rows,
            'errors' => $errors,
            'skipped' => $skipped,
        ];
    }
}
