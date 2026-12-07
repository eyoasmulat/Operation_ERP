<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Access\AccessController;
use App\Models\PayrollCalculationBase;
use App\Models\PayrollPensionSetting;
use App\Models\PayrollTaxBracket;
use App\Models\PayrollTaxSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class PayrollStatutoryConfigurationController extends AccessController
{
   mines which dataset Yajra should receive.
     */
    public function index(Request $request): Response|JsonResponse
    {
        
        if (
            $request->isMethod('GET')
            && $request->expectsJson()
            && $request->has('draw')
        ) {
            return match ($request->query('table')) {
                'tax' => $this->taxSchedulesTable($request),
                'pension' => $this->pensionSettingsTable($request),
                default => response()->json([
                    'message' => 'Invalid statutory configuration table.',
                ], 422),
            };
        }

        $taxSchedules = PayrollTaxSchedule::query()
            ->with([
                'brackets' => fn ($query) => $query
                    ->orderBy('sort_order')
                    ->orderBy('minimum_income'),
            ])
            ->orderByDesc('effective_from')
            ->orderBy('name')
            ->get();

        $pensionSettings = PayrollPensionSetting::query()
            ->with('calculationBase:id,name,code,is_active')
            ->orderByDesc('effective_from')
            ->orderBy('name')
            ->get();

        $calculationBases = PayrollCalculationBase::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'code',
                'is_taxable',
                'is_pensionable',
            ]);

        return Inertia::render(
            'hr/payroll/statutory-configuration/index',
            [
                'taxSchedules' => $taxSchedules,
                'pensionSettings' => $pensionSettings,
                'calculationBases' => $calculationBases,

                'can' => [
                    'manageTax' => $request->user()
                        ->can('payroll.manage_tax'),

                    'managePension' => $request->user()
                        ->can('payroll.manage_pension'),
                ],
            ]
        );
    }

   

    private function taxSchedulesTable(Request $request): JsonResponse
    {
        $query = PayrollTaxSchedule::query()
            ->select('payroll_tax_schedules.*')
            ->withCount('brackets')
            ->orderByDesc('effective_from')
            ->orderBy('name');

        $canManage = $request->user()
            ->can('payroll.manage_tax');

        return DataTables::eloquent($query)
            ->filterColumn(
                'name',
                function (Builder $query, string $keyword): void {
                    $query->where(
                        'payroll_tax_schedules.name',
                        'like',
                        "%{$keyword}%"
                    );
                }
            )
            ->filterColumn(
                'code',
                function (Builder $query, string $keyword): void {
                    $query->where(
                        'payroll_tax_schedules.code',
                        'like',
                        "%{$keyword}%"
                    );
                }
            )
            ->filterColumn(
                'country_code',
                function (Builder $query, string $keyword): void {
                    $query->where(
                        'payroll_tax_schedules.country_code',
                        'like',
                        "%{$keyword}%"
                    );
                }
            )
            ->filterColumn(
                'currency_code',
                function (Builder $query, string $keyword): void {
                    $query->where(
                        'payroll_tax_schedules.currency_code',
                        'like',
                        "%{$keyword}%"
                    );
                }
            )
            ->editColumn(
                'effective_from',
                fn (PayrollTaxSchedule $schedule): string =>
                    $schedule->effective_from?->format('Y-m-d') ?? '—'
            )
            ->editColumn(
                'effective_to',
                fn (PayrollTaxSchedule $schedule): string =>
                    $schedule->effective_to?->format('Y-m-d') ?? 'No end date'
            )
            ->editColumn(
                'is_active',
                fn (PayrollTaxSchedule $schedule): string =>
                    $schedule->is_active ? 'Active' : 'Inactive'
            )
            ->addColumn(
                'actions',
                function (PayrollTaxSchedule $schedule) use ($canManage): string {
                    if (! $canManage) {
                        return '<span class="text-muted-foreground">—</span>';
                    }

                    $editAttributes = [
                        'data-action' => 'statutory-tax-edit',
                        'data-id' => $schedule->id,
                        'data-name' => $schedule->name,
                        'data-code' => $schedule->code,
                        'data-country-code' => $schedule->country_code,
                        'data-currency-code' => $schedule->currency_code,
                        'data-effective-from' =>
                            $schedule->effective_from?->format('Y-m-d') ?? '',
                        'data-effective-to' =>
                            $schedule->effective_to?->format('Y-m-d') ?? '',
                        'data-is-active' => $schedule->is_active ? '1' : '0',
                        'data-notes' => $schedule->notes ?? '',
                    ];

                    $attributes = '';

                    foreach ($editAttributes as $name => $value) {
                        $attributes .= ' ' . $name . '="' . e((string) $value) . '"';
                    }

                    $html = '<div class="flex items-center justify-end gap-1">';

                    // Edit tax schedule
                    $html .= '<button type="button"'
                        . $attributes
                        . ' title="Edit tax schedule"'
                        . ' aria-label="Edit tax schedule"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md'
                        . ' text-muted-foreground hover:bg-accent hover:text-accent-foreground">';

                    $html .= $this->editIconSvg() . '</button>';

                    // Manage tax brackets
                    $html .= '<button type="button"'
                        . ' data-action="statutory-tax-brackets"'
                        . ' data-id="' . $schedule->id . '"'
                        . ' title="Manage tax brackets"'
                        . ' aria-label="Manage tax brackets"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md'
                        . ' text-muted-foreground hover:bg-accent hover:text-accent-foreground">';

                    $html .= $this->bracketsIconSvg() . '</button>';

                    // Activate / deactivate tax schedule
                    $html .= '<button type="button"'
                        . ' data-action="statutory-tax-toggle"'
                        . ' data-id="' . $schedule->id . '"'
                        . ' data-active="' . ($schedule->is_active ? '1' : '0') . '"'
                        . ' title="' . ($schedule->is_active ? 'Deactivate' : 'Activate') . ' tax schedule"'
                        . ' aria-label="' . ($schedule->is_active ? 'Deactivate' : 'Activate') . ' tax schedule"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md'
                        . ' text-muted-foreground hover:bg-accent hover:text-accent-foreground">';

                    $html .= $this->powerIconSvg() . '</button>';

                    return $html . '</div>';
                }
            )
            ->rawColumns(['actions'])
            ->toJson();
    }

    private function pensionSettingsTable(Request $request): JsonResponse
    {
        $query = PayrollPensionSetting::query()
            ->select('payroll_pension_settings.*')
            ->with('calculationBase:id,name,code,is_active')
            ->orderByDesc('effective_from')
            ->orderBy('name');

        $canManage = $request->user()
            ->can('payroll.manage_pension');

        return DataTables::eloquent($query)
            ->filterColumn(
                'name',
                function (Builder $query, string $keyword): void {
                    $query->where(
                        'payroll_pension_settings.name',
                        'like',
                        "%{$keyword}%"
                    );
                }
            )
            ->filterColumn(
                'code',
                function (Builder $query, string $keyword): void {
                    $query->where(
                        'payroll_pension_settings.code',
                        'like',
                        "%{$keyword}%"
                    );
                }
            )
            ->filterColumn(
                'country_code',
                function (Builder $query, string $keyword): void {
                    $query->where(
                        'payroll_pension_settings.country_code',
                        'like',
                        "%{$keyword}%"
                    );
                }
            )
            ->filterColumn(
                'currency_code',
                function (Builder $query, string $keyword): void {
                    $query->where(
                        'payroll_pension_settings.currency_code',
                        'like',
                        "%{$keyword}%"
                    );
                }
            )
            ->addColumn(
                'calculation_base_name',
                fn (PayrollPensionSetting $setting): string =>
                    $setting->calculationBase?->name ?? 'Not selected'
            )
            ->editColumn(
                'employee_contribution_rate',
                fn (PayrollPensionSetting $setting): string =>
                    number_format((float) $setting->employee_contribution_rate, 2) . '%'
            )
            ->editColumn(
                'employer_contribution_rate',
                fn (PayrollPensionSetting $setting): string =>
                    number_format((float) $setting->employer_contribution_rate, 2) . '%'
            )
            ->editColumn(
                'effective_from',
                fn (PayrollPensionSetting $setting): string =>
                    $setting->effective_from?->format('Y-m-d') ?? '—'
            )
            ->editColumn(
                'effective_to',
                fn (PayrollPensionSetting $setting): string =>
                    $setting->effective_to?->format('Y-m-d') ?? 'No end date'
            )
            ->editColumn(
                'is_active',
                fn (PayrollPensionSetting $setting): string =>
                    $setting->is_active ? 'Active' : 'Inactive'
            )
            ->addColumn(
                'actions',
                function (PayrollPensionSetting $setting) use ($canManage): string {
                    if (! $canManage) {
                        return '<span class="text-muted-foreground">—</span>';
                    }

                    $editAttributes = [
                        'data-action' => 'statutory-pension-edit',
                        'data-id' => $setting->id,
                        'data-name' => $setting->name,
                        'data-code' => $setting->code,
                        'data-country-code' => $setting->country_code,
                        'data-currency-code' => $setting->currency_code,
                        'data-employee-rate' => $setting->employee_contribution_rate,
                        'data-employer-rate' => $setting->employer_contribution_rate,
                        'data-calculation-base-id' =>
                            $setting->calculation_base_id ?? '',
                        'data-effective-from' =>
                            $setting->effective_from?->format('Y-m-d') ?? '',
                        'data-effective-to' =>
                            $setting->effective_to?->format('Y-m-d') ?? '',
                        'data-is-active' => $setting->is_active ? '1' : '0',
                        'data-notes' => $setting->notes ?? '',
                    ];

                    $attributes = '';

                    foreach ($editAttributes as $name => $value) {
                        $attributes .= ' ' . $name . '="' . e((string) $value) . '"';
                    }

                    $html = '<div class="flex items-center justify-end gap-1">';

                    // Edit pension setting
                    $html .= '<button type="button"'
                        . $attributes
                        . ' title="Edit pension setting"'
                        . ' aria-label="Edit pension setting"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md'
                        . ' text-muted-foreground hover:bg-accent hover:text-accent-foreground">';

                    $html .= $this->editIconSvg() . '</button>';

                    // Activate / deactivate pension setting
                    $html .= '<button type="button"'
                        . ' data-action="statutory-pension-toggle"'
                        . ' data-id="' . $setting->id . '"'
                        . ' data-active="' . ($setting->is_active ? '1' : '0') . '"'
                        . ' title="' . ($setting->is_active ? 'Deactivate' : 'Activate') . ' pension setting"'
                        . ' aria-label="' . ($setting->is_active ? 'Deactivate' : 'Activate') . ' pension setting"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md'
                        . ' text-muted-foreground hover:bg-accent hover:text-accent-foreground">';

                    $html .= $this->powerIconSvg() . '</button>';

                    return $html . '</div>';
                }
            )
            ->rawColumns(['actions'])
            ->toJson();
    }

   

    public function storeTaxSchedule(Request $request): RedirectResponse
    {
        PayrollTaxSchedule::create(
            $this->validatedTaxScheduleData($request)
        );

        return back()->with(
            'success',
            'Income tax schedule created successfully.'
        );
    }

    public function updateTaxSchedule(
        Request $request,
        PayrollTaxSchedule $taxSchedule
    ): RedirectResponse {
        $taxSchedule->update(
            $this->validatedTaxScheduleData($request, $taxSchedule)
        );

        return back()->with(
            'success',
            'Income tax schedule updated successfully.'
        );
    }

    public function toggleTaxSchedule(
        PayrollTaxSchedule $taxSchedule
    ): RedirectResponse {
        $taxSchedule->update([
            'is_active' => ! $taxSchedule->is_active,
        ]);

        return back()->with(
            'success',
            $taxSchedule->is_active
                ? 'Income tax schedule activated successfully.'
                : 'Income tax schedule deactivated successfully.'
        );
    }

    

    public function storeTaxBracket(
        Request $request,
        PayrollTaxSchedule $taxSchedule
    ): RedirectResponse {
        PayrollTaxBracket::create([
            ...$this->validatedTaxBracketData($request),
            'tax_schedule_id' => $taxSchedule->id,
        ]);

        return back()->with(
            'success',
            'Tax bracket added successfully.'
        );
    }

    public function updateTaxBracket(
        Request $request,
        PayrollTaxBracket $taxBracket
    ): RedirectResponse {
        $taxBracket->update(
            $this->validatedTaxBracketData($request)
        );

        return back()->with(
            'success',
            'Tax bracket updated successfully.'
        );
    }

    public function deleteTaxBracket(
        PayrollTaxBracket $taxBracket
    ): RedirectResponse {
        $taxBracket->delete();

        return back()->with(
            'success',
            'Tax bracket deleted successfully.'
        );
    }

    

    public function storePensionSetting(Request $request): RedirectResponse
    {
        PayrollPensionSetting::create(
            $this->validatedPensionData($request)
        );

        return back()->with(
            'success',
            'Pension settings created successfully.'
        );
    }

    public function updatePensionSetting(
        Request $request,
        PayrollPensionSetting $pensionSetting
    ): RedirectResponse {
        $pensionSetting->update(
            $this->validatedPensionData($request, $pensionSetting)
        );

        return back()->with(
            'success',
            'Pension settings updated successfully.'
        );
    }

    public function togglePensionSetting(
        PayrollPensionSetting $pensionSetting
    ): RedirectResponse {
        $pensionSetting->update([
            'is_active' => ! $pensionSetting->is_active,
        ]);

        return back()->with(
            'success',
            $pensionSetting->is_active
                ? 'Pension settings activated successfully.'
                : 'Pension settings deactivated successfully.'
        );
    }

    

    private function validatedTaxScheduleData(
        Request $request,
        ?PayrollTaxSchedule $taxSchedule = null
    ): array {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],

            'code' => [
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('payroll_tax_schedules', 'code')
                    ->ignore($taxSchedule?->id),
            ],

            'country_code' => [
                'required',
                'string',
                'size:2',
                'alpha',
            ],

            'currency_code' => [
                'required',
                'string',
                'size:3',
                'alpha',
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

    private function validatedTaxBracketData(Request $request): array
    {
        return $request->validate([
            'minimum_income' => [
                'required',
                'numeric',
                'min:0',
                'max:999999999999.99',
            ],

            'maximum_income' => [
                'nullable',
                'numeric',
                'gt:minimum_income',
                'max:999999999999.99',
            ],

            'tax_rate' => [
                'required',
                'numeric',
                'min:0',
                'max:100',
            ],

            'deductible_amount' => [
                'required',
                'numeric',
                'min:0',
                'max:999999999999.99',
            ],

            'sort_order' => ['required', 'integer', 'min:0'],
        ]);
    }

    private function validatedPensionData(
        Request $request,
        ?PayrollPensionSetting $pensionSetting = null
    ): array {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],

            'code' => [
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('payroll_pension_settings', 'code')
                    ->ignore($pensionSetting?->id),
            ],

            'country_code' => [
                'required',
                'string',
                'size:2',
                'alpha',
            ],

            'currency_code' => [
                'required',
                'string',
                'size:3',
                'alpha',
            ],

            'employee_contribution_rate' => [
                'required',
                'numeric',
                'min:0',
                'max:100',
            ],

            'employer_contribution_rate' => [
                'required',
                'numeric',
                'min:0',
                'max:100',
            ],

            'calculation_base_id' => [
                'nullable',
                'integer',
                Rule::exists('payroll_calculation_bases', 'id')
                    ->where('is_active', true),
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

    

    private function editIconSvg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg"'
            . ' width="16" height="16" viewBox="0 0 24 24"'
            . ' fill="none" stroke="currentColor" stroke-width="2"'
            . ' stroke-linecap="round" stroke-linejoin="round"'
            . ' aria-hidden="true">'
            . '<path d="M12 20h9"/>'
            . '<path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/>'
            . '</svg>';
    }

    
    private function bracketsIconSvg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg"'
            . ' width="16" height="16" viewBox="0 0 24 24"'
            . ' fill="none" stroke="currentColor" stroke-width="2"'
            . ' stroke-linecap="round" stroke-linejoin="round"'
            . ' aria-hidden="true">'
            . '<path d="m12 2 8 4-8 4-8-4 8-4Z"/>'
            . '<path d="m4 12 8 4 8-4"/>'
            . '<path d="m4 16 8 4 8-4"/>'
            . '</svg>';
    }

    private function powerIconSvg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg"'
            . ' width="16" height="16" viewBox="0 0 24 24"'
            . ' fill="none" stroke="currentColor" stroke-width="2"'
            . ' stroke-linecap="round" stroke-linejoin="round"'
            . ' aria-hidden="true">'
            . '<path d="M18.36 6.64a9 9 0 1 1-12.72 0"/>'
            . '<path d="M12 2v10"/>'
            . '</svg>';
    }
}
