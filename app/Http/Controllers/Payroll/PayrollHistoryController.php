<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Access\AccessController;
use App\Models\PayrollSavedRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class PayrollHistoryController extends AccessController
{
    
    public function index(Request $request): Response
    {
        $filters = [
            'period' => (string) $request->query('period', ''),
            'currency_code' => (string) $request->query('currency_code', ''),
            'status' => (string) $request->query('status', ''),
        ];

        $currencies = PayrollSavedRecord::query()
            ->whereNotNull('currency_code')
            ->distinct()
            ->orderBy('currency_code')
            ->pluck('currency_code')
            ->values();

        $statuses = PayrollSavedRecord::query()
            ->whereNotNull('status')
            ->distinct()
            ->orderBy('status')
            ->pluck('status')
            ->values();

        return Inertia::render('hr/payroll/history/index', [
            'filters' => $filters,
            'currencies' => $currencies,
            'statuses' => $statuses,
        ]);
    }

    
    public function data(Request $request)
    {
        $query = PayrollSavedRecord::query()
            ->select([
                'id',
                'employee_salary_id',
                'employee_profile_id',
                'period_date',
                'country_code',
                'currency_code',
                'employee_number',
                'employee_name',
                'basic_salary',
                'gross_salary',
                'income_tax',
                'employee_pension',
                'other_deductions',
                'total_deductions',
                'net_salary',
                'status',
                'calculation_status',
                'saved_at',
            ]);

        $this->applyFilters($query, $request);

        return DataTables::eloquent($query)
            ->filterColumn('employee', function (
                Builder $query,
                string $keyword
            ): void {
                $query->where(function (Builder $subQuery) use ($keyword) {
                    $subQuery
                        ->where('employee_name', 'like', "%{$keyword}%")
                        ->orWhere('employee_number', 'like', "%{$keyword}%");
                });
            })
            ->addColumn('employee', function (
                PayrollSavedRecord $record
            ): string {
                $name = e($record->employee_name ?: 'Employee unavailable');
                $number = e($record->employee_number ?: '—');

                return '<div class="flex flex-col">'
                    . '<span class="font-medium">' . $name . '</span>'
                    . '<span class="text-xs text-muted-foreground">'
                    . $number
                    . '</span>'
                    . '</div>';
            })
            ->editColumn('period_date', function (
                PayrollSavedRecord $record
            ): string {
                return $record->period_date?->format('Y-m-d') ?? '—';
            })
            ->editColumn('basic_salary', fn (
                PayrollSavedRecord $record
            ): string => number_format((float) $record->basic_salary, 2))
            ->editColumn('gross_salary', fn (
                PayrollSavedRecord $record
            ): string => number_format((float) $record->gross_salary, 2))
            ->editColumn('income_tax', fn (
                PayrollSavedRecord $record
            ): string => number_format((float) $record->income_tax, 2))
            ->editColumn('employee_pension', fn (
                PayrollSavedRecord $record
            ): string => number_format((float) $record->employee_pension, 2))
            ->editColumn('other_deductions', fn (
                PayrollSavedRecord $record
            ): string => number_format((float) $record->other_deductions, 2))
            ->editColumn('total_deductions', fn (
                PayrollSavedRecord $record
            ): string => number_format((float) $record->total_deductions, 2))
            ->editColumn('net_salary', fn (
                PayrollSavedRecord $record
            ): string => number_format((float) $record->net_salary, 2))
            ->addColumn('actions', function (
                PayrollSavedRecord $record
            ): string {
                return '<div class="flex items-center justify-end gap-1">'
                    . '<button type="button"'
                    . ' data-action="payroll-history-view"'
                    . ' data-id="' . $record->id . '"'
                    . ' title="View payroll details"'
                    . ' aria-label="View payroll details"'
                    . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">'
                    . '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                    . '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/>'
                    . '<circle cx="12" cy="12" r="3"/>'
                    . '</svg>'
                    . '</button>'
                    . '</div>';
            })
            ->rawColumns(['employee', 'actions'])
            ->toJson();
    }

    
    public function show(PayrollSavedRecord $record): Response
    {
        return Inertia::render('hr/payroll/history/show', [
            'record' => [
                'id' => $record->id,
                'employee_salary_id' => $record->employee_salary_id,
                'employee_profile_id' => $record->employee_profile_id,
                'employee_number' => $record->employee_number,
                'employee_name' => $record->employee_name,
                'period_date' => $record->period_date?->format('Y-m-d'),
                'country_code' => $record->country_code,
                'currency_code' => $record->currency_code,

                'basic_salary' => (float) $record->basic_salary,
                'gross_salary' => (float) $record->gross_salary,
                'taxable_income' => (float) $record->taxable_income,
                'pensionable_income' => (float) $record->pensionable_income,

                'income_tax' => (float) $record->income_tax,
                'employee_pension' => (float) $record->employee_pension,
                'employer_pension' => (float) $record->employer_pension,
                'other_deductions' => (float) $record->other_deductions,
                'statutory_deductions' => (float) $record->statutory_deductions,
                'total_deductions' => (float) $record->total_deductions,

                'net_before_statutory' => (float) $record->net_before_statutory,
                'net_salary' => (float) $record->net_salary,
                'total_employer_cost' => (float) $record->total_employer_cost,

                'status' => $record->status,
                'calculation_status' => $record->calculation_status,
                'saved_at' => $record->saved_at?->format('Y-m-d H:i:s'),
                'calculation_data' => $record->calculation_data,
            ],
        ]);
    }

    
    private function applyFilters(
        Builder $query,
        Request $request
    ): void {
        $period = (string) $request->query('period', '');
        $currency = (string) $request->query('currency_code', '');
        $status = (string) $request->query('status', '');

        if (preg_match('/^\d{4}-\d{2}$/', $period)) {
            [$year, $month] = explode('-', $period);

            $query
                ->whereYear('period_date', (int) $year)
                ->whereMonth('period_date', (int) $month);
        }

        if ($currency !== '') {
            $query->where('currency_code', $currency);
        }

        if ($status !== '') {
            $query->where('status', $status);
        }
    }
}
