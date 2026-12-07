<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Access\AccessController;
use App\Models\PayrollSavedRecord;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class PayrollApprovalController extends AccessController
{
    /**
     * Display the payroll approval queue.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'period' => (string) $request->query('period', ''),
            'currency_code' => (string) $request->query('currency_code', ''),
            'status' => (string) $request->query('status', ''),
        ];

        $currencies = PayrollSavedRecord::query()
            ->whereNotNull('currency_code')
            ->whereIn('status', ['pending_approval', 'approved'])
            ->distinct()
            ->orderBy('currency_code')
            ->pluck('currency_code')
            ->values();

        return Inertia::render('hr/payroll/approvals/index', [
            'filters' => $filters,
            'currencies' => $currencies,
            'statuses' => ['pending_approval', 'approved'],
        ]);
    }

    /**
     * Return payroll records awaiting approval or finalization.
     */
    public function data(Request $request)
    {
        $query = PayrollSavedRecord::query()
            ->select([
                'id',
                'period_date',
                'currency_code',
                'employee_number',
                'employee_name',
                'basic_salary',
                'gross_salary',
                'income_tax',
                'employee_pension',
                'net_salary',
                'status',
                'submitted_at',
                'submitted_by',
                'approved_at',
            ])
            ->whereIn('status', ['pending_approval', 'approved']);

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

        if (in_array($status, ['pending_approval', 'approved'], true)) {
            $query->where('status', $status);
        }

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
            ->editColumn('period_date', fn (
                PayrollSavedRecord $record
            ): string => $record->period_date?->format('Y-m-d') ?? '—')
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
            ->editColumn('net_salary', fn (
                PayrollSavedRecord $record
            ): string => number_format((float) $record->net_salary, 2))
            ->editColumn('submitted_at', fn (
                PayrollSavedRecord $record
            ): string => $record->submitted_at?->format('Y-m-d H:i') ?? '—')
            ->addColumn('actions', function (
                PayrollSavedRecord $record
            ): string {
                $buttons = '';

                if ($record->status === 'pending_approval') {
                    $buttons .= '<button type="button"'
                        . ' data-action="payroll-approval-approve"'
                        . ' data-id="' . $record->id . '"'
                        . ' title="Approve payroll"'
                        . ' aria-label="Approve payroll"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-accent-foreground">'
                        . '<span aria-hidden="true">✓</span>'
                        . '</button>';

                    $buttons .= '<button type="button"'
                        . ' data-action="payroll-approval-reject"'
                        . ' data-id="' . $record->id . '"'
                        . ' title="Reject payroll"'
                        . ' aria-label="Reject payroll"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-destructive">'
                        . '<span aria-hidden="true">✕</span>'
                        . '</button>';
                }

                if ($record->status === 'approved') {
                    $buttons .= '<button type="button"'
                        . ' data-action="payroll-approval-finalize"'
                        . ' data-id="' . $record->id . '"'
                        . ' title="Finalize payroll"'
                        . ' aria-label="Finalize payroll"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-accent-foreground">'
                        . '<span aria-hidden="true">✓</span>'
                        . '</button>';
                }

                return '<div class="flex items-center justify-end gap-1">'
                    . $buttons
                    . '</div>';
            })
            ->rawColumns(['employee', 'actions'])
            ->toJson();
    }

    /**
     * Submit a draft or rejected payroll record for approval.
     */
    public function submit(PayrollSavedRecord $record): RedirectResponse
    {
        try {
            DB::transaction(function () use ($record): void {
                $record = PayrollSavedRecord::query()
                    ->lockForUpdate()
                    ->findOrFail($record->id);

                if (! in_array($record->status, ['draft', 'rejected'], true)) {
                    throw new DomainException(
                        'Only draft or rejected payroll records can be submitted.'
                    );
                }

                $record->status = 'pending_approval';
                $record->submitted_at = now();
                $record->submitted_by = Auth::id();

                $record->rejected_at = null;
                $record->rejected_by = null;
                $record->rejection_reason = null;

                $record->save();
            });

            return back()->with(
                'success',
                'Payroll record submitted for approval.'
            );
        } catch (\Throwable $e) {
            return $this->failure($e);
        }
    }

    /**
     * Approve a submitted payroll record.
     */
    public function approve(PayrollSavedRecord $record): RedirectResponse
    {
        try {
            DB::transaction(function () use ($record): void {
                $record = PayrollSavedRecord::query()
                    ->lockForUpdate()
                    ->findOrFail($record->id);

                if ($record->status !== 'pending_approval') {
                    throw new DomainException(
                        'Only pending payroll records can be approved.'
                    );
                }

                if ((int) $record->submitted_by === (int) Auth::id()) {
                    throw new DomainException(
                        'You cannot approve a payroll record that you submitted.'
                    );
                }

                $record->status = 'approved';
                $record->approved_at = now();
                $record->approved_by = Auth::id();

                $record->save();
            });

            return back()->with(
                'success',
                'Payroll record approved successfully.'
            );
        } catch (\Throwable $e) {
            return $this->failure($e);
        }
    }

    /**
     * Reject a submitted payroll record.
     */
    public function reject(
        Request $request,
        PayrollSavedRecord $record
    ): RedirectResponse {
        $validated = $request->validate([
            'rejection_reason' => [
                'required',
                'string',
                'min:5',
                'max:2000',
            ],
        ]);

        try {
            DB::transaction(function () use ($record, $validated): void {
                $record = PayrollSavedRecord::query()
                    ->lockForUpdate()
                    ->findOrFail($record->id);

                if ($record->status !== 'pending_approval') {
                    throw new DomainException(
                        'Only pending payroll records can be rejected.'
                    );
                }

                if ((int) $record->submitted_by === (int) Auth::id()) {
                    throw new DomainException(
                        'You cannot reject a payroll record that you submitted.'
                    );
                }

                $record->status = 'rejected';
                $record->rejected_at = now();
                $record->rejected_by = Auth::id();
                $record->rejection_reason = $validated['rejection_reason'];

                $record->save();
            });

            return back()->with(
                'success',
                'Payroll record rejected.'
            );
        } catch (\Throwable $e) {
            return $this->failure($e);
        }
    }

    /**
     * Finalize an approved payroll record.
     */
    public function finalize(PayrollSavedRecord $record): RedirectResponse
    {
        try {
            DB::transaction(function () use ($record): void {
                $record = PayrollSavedRecord::query()
                    ->lockForUpdate()
                    ->findOrFail($record->id);

                if ($record->status !== 'approved') {
                    throw new DomainException(
                        'Only approved payroll records can be finalized.'
                    );
                }

                $record->status = 'finalized';
                $record->finalized_at = now();
                $record->finalized_by = Auth::id();

                $record->save();
            });

            return back()->with(
                'success',
                'Payroll record finalized successfully.'
            );
        } catch (\Throwable $e) {
            return $this->failure($e);
        }
    }
}
