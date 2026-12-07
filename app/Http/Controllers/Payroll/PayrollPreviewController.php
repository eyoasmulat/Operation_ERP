<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Access\AccessController;
use App\Models\EmployeeSalary;
use App\Models\PayrollSavedRecord;
use App\Services\Payroll\PayrollStatutoryCalculator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

class PayrollPreviewController extends AccessController
{
    public function index(Request $request): Response
    {
        $periodDate = $request->query('period_date', now()->toDateString());

        $countryCode = strtoupper(
            (string) $request->query('country_code', 'ET')
        );

        $selectedSalaryId = $request->query('employee_salary_id');

        $result = $request->session()->get('payroll_preview_result');

        return $this->renderPreview(
            periodDate: $periodDate,
            countryCode: $countryCode,
            selectedSalaryId: $selectedSalaryId
                ? (int) $selectedSalaryId
                : ($result['employee_salary_id'] ?? null),
            result: $result
        );
    }

    public function calculate(
        Request $request,
        PayrollStatutoryCalculator $calculator
    ): RedirectResponse {
        $data = $request->validate([
            'employee_salary_id' => [
                'required',
                'integer',
                'exists:employee_salaries,id',
            ],
            'period_date' => ['required', 'date'],
            'country_code' => [
                'required',
                'string',
                'size:2',
                'regex:/^[A-Za-z]{2}$/',
            ],
        ]);

        $periodDate = Carbon::parse($data['period_date'])->toDateString();
        $countryCode = strtoupper($data['country_code']);

        $salary = EmployeeSalary::query()
            ->with('employee:id,employee_number,full_name,job_title')
            ->where('status', 'active')
            ->findOrFail((int) $data['employee_salary_id']);

        try {
            $result = $calculator->calculate(
                $salary,
                $periodDate,
                $countryCode
            );
        } catch (InvalidArgumentException | RuntimeException $exception) {
            throw ValidationException::withMessages([
                'employee_salary_id' => $exception->getMessage(),
            ]);
        }

        $request->session()->put('payroll_preview_result', $result);

        return redirect()
            ->route('hr.payroll.preview.index', [
                'employee_salary_id' => $salary->id,
                'period_date' => $periodDate,
                'country_code' => $countryCode,
            ])
            ->with('success', 'Payroll calculated successfully.');
    }

    public function store(
        Request $request,
        PayrollStatutoryCalculator $calculator
    ): RedirectResponse {
        $data = $request->validate([
            'employee_salary_id' => [
                'required',
                'integer',
                'exists:employee_salaries,id',
            ],
            'period_date' => ['required', 'date'],
            'country_code' => [
                'required',
                'string',
                'size:2',
                'regex:/^[A-Za-z]{2}$/',
            ],
        ]);

        $periodDate = Carbon::parse($data['period_date'])->toDateString();
        $periodMonth = Carbon::parse($periodDate)->format('Y-m');
        $countryCode = strtoupper($data['country_code']);

        $salary = EmployeeSalary::query()
            ->with('employee:id,employee_number,full_name,job_title')
            ->where('status', 'active')
            ->findOrFail((int) $data['employee_salary_id']);

       
        $alreadySaved = PayrollSavedRecord::query()
            ->where('employee_profile_id', $salary->employee_profile_id)
            ->where('period_month', $periodMonth)
            ->exists();

        if ($alreadySaved) {
            throw ValidationException::withMessages([
                'employee_salary_id' =>
                    'A payroll record has already been saved for this employee and period.',
            ]);
        }

        try {
            $result = $calculator->calculate(
                $salary,
                $periodDate,
                $countryCode
            );
        } catch (InvalidArgumentException | RuntimeException $exception) {
            throw ValidationException::withMessages([
                'employee_salary_id' => $exception->getMessage(),
            ]);
        }

        $totals = $result['totals'];

        try {
            DB::transaction(function () use (
                $salary,
                $result,
                $totals,
                $periodDate,
                $periodMonth,
                $countryCode
            ): void {
                PayrollSavedRecord::create([
                    'employee_salary_id' => $salary->id,
                    'employee_profile_id' => $salary->employee_profile_id,

                    'period_date' => $periodDate,
                    'period_month' => $periodMonth,
                    'country_code' => $countryCode,
                    'currency_code' => $result['currency_code'],

                    'employee_number' => $result['employee_number']
                        ?? $salary->employee?->employee_number,

                    'employee_name' => $result['employee_name']
                        ?? $salary->employee?->full_name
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

                    'statutory_deductions' => $totals['statutory_deductions'],
                    'total_deductions' => $totals['total_deductions'],

                    'net_before_statutory' => $totals['net_before_statutory'],
                    'net_salary' => $totals['net_salary'],
                    'total_employer_cost' => $totals['total_employer_cost'],

                    'calculation_data' => $result,

                    'status' => 'draft',
                    'calculation_status' => $result['calculation_status']
                        ?? 'calculated',

                    'saved_by' => auth()->id(),
                    'saved_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            // Also protect against simultaneous duplicate save requests.
            $duplicateExists = PayrollSavedRecord::query()
                ->where('employee_profile_id', $salary->employee_profile_id)
                ->where('period_month', $periodMonth)
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'employee_salary_id' =>
                        'A payroll record has already been saved for this employee and period.',
                ]);
            }

            throw $exception;
        }

        $request->session()->put('payroll_preview_result', $result);

        return redirect()
            ->route('hr.payroll.preview.index', [
                'employee_salary_id' => $salary->id,
                'period_date' => $periodDate,
                'country_code' => $countryCode,
            ])
            ->with('success', 'Payroll successfully saved as a draft.');
    }

    private function renderPreview(
        string $periodDate,
        string $countryCode,
        ?int $selectedSalaryId,
        ?array $result
    ): Response {
        $salaries = EmployeeSalary::query()
            ->with('employee:id,employee_number,full_name,job_title')
            ->where('status', 'active')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeSalary $salary): array => [
                'id' => $salary->id,
                'employee_profile_id' => $salary->employee_profile_id,
                'employee_number' => $salary->employee?->employee_number,
                'employee_name' => $salary->employee?->full_name
                    ?? 'Employee unavailable',
                'job_title' => $salary->employee?->job_title,
                'basic_salary' => (float) $salary->basic_salary,
                'currency_code' => $salary->currency_code,
                'effective_from' => $salary->effective_from?->toDateString(),
                'effective_to' => $salary->effective_to?->toDateString(),
            ])
            ->values();

        $savedRecords = PayrollSavedRecord::query()
            ->orderByDesc('saved_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (PayrollSavedRecord $record): array => [
                'id' => $record->id,
                'employee_salary_id' => $record->employee_salary_id,
                'employee_number' => $record->employee_number,
                'employee_name' => $record->employee_name,
                'period_date' => Carbon::parse(
                    $record->period_date
                )->toDateString(),
                'country_code' => $record->country_code,
                'currency_code' => $record->currency_code,
                'gross_salary' => (float) $record->gross_salary,
                'income_tax' => (float) $record->income_tax,
                'employee_pension' => (float) $record->employee_pension,
                'net_salary' => (float) $record->net_salary,
                'status' => $record->status,
                'saved_at' => $record->saved_at
                    ? Carbon::parse($record->saved_at)
                        ->format('Y-m-d H:i:s')
                    : null,
            ])
            ->values();

        return Inertia::render(
            'hr/payroll/preview/index',
            [
                'salaries' => $salaries,
                'periodDate' => $periodDate,
                'countryCode' => $countryCode,
                'selectedSalaryId' => $selectedSalaryId,
                'result' => $result,
                'savedRecords' => $savedRecords,
            ]
        );
    }
}
