<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Access\AccessController;
use App\Models\PayrollCalculationBase;
use App\Models\SalaryComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class PayrollCalculationBaseController extends AccessController
{
    public function index(Request $request): Response
    {
        $components = SalaryComponent::query()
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
            ]);

        return Inertia::render(
            'hr/payroll/calculation-bases/index',
            [
                'can' => [
                    'manage' => $request->user()
                        ->can('payroll.manage_components'),
                ],
                'components' => $components,
            ]
        );
    }

    public function data(Request $request): JsonResponse
    {
        $query = PayrollCalculationBase::query()
            ->select('payroll_calculation_bases.*')
            ->withCount('salaryComponents')
            ->orderBy('name');

        $canManage = $request->user()
            ->can('payroll.manage_components');

        return DataTables::eloquent($query)
            ->filterColumn(
                'name',
                function (Builder $query, string $keyword): void {
                    $query->where('name', 'like', "%{$keyword}%");
                }
            )
            ->filterColumn(
                'code',
                function (Builder $query, string $keyword): void {
                    $query->where('code', 'like', "%{$keyword}%");
                }
            )
            ->editColumn(
                'is_active',
                fn (PayrollCalculationBase $base): string =>
                    $base->is_active ? 'Active' : 'Inactive'
            )
            ->editColumn(
                'effective_from',
                fn (PayrollCalculationBase $base): string =>
                    $base->effective_from?->format('Y-m-d') ?? '—'
            )
            ->editColumn(
                'effective_to',
                fn (PayrollCalculationBase $base): string =>
                    $base->effective_to?->format('Y-m-d') ?? '—'
            )
            ->addColumn(
                'actions',
                function (PayrollCalculationBase $base) use ($canManage): string {
                    if (! $canManage) {
                        return '<span class="text-muted-foreground">—</span>';
                    }

                    $attributes = [
                        'data-action' => 'calculation-base-edit',
                        'data-id' => $base->id,
                        'data-name' => $base->name,
                        'data-code' => $base->code,
                        'data-description' => $base->description ?? '',
                        'data-definition' => json_encode(
                            $base->definition,
                            JSON_HEX_APOS
                                | JSON_HEX_QUOT
                                | JSON_HEX_AMP
                                | JSON_HEX_TAG
                        ) ?: '{}',

                        // Tax and pension flags
                        'data-is-taxable' => $base->is_taxable ? '1' : '0',
                        'data-is-pensionable' => $base->is_pensionable ? '1' : '0',

                        'data-is-active' => $base->is_active ? '1' : '0',
                        'data-effective-from' =>
                            $base->effective_from?->format('Y-m-d') ?? '',
                        'data-effective-to' =>
                            $base->effective_to?->format('Y-m-d') ?? '',
                    ];

                    $htmlAttributes = '';

                    foreach ($attributes as $name => $value) {
                        $htmlAttributes .= ' '
                            . $name . '="' . e((string) $value) . '"';
                    }

                    $html = '<div class="flex items-center justify-end gap-1">';

                    $html .= '<button type="button"'
                        . $htmlAttributes
                        . ' title="Edit calculation base"'
                        . ' aria-label="Edit calculation base"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md'
                        . ' text-muted-foreground transition-colors hover:bg-accent'
                        . ' hover:text-accent-foreground focus-visible:outline-none'
                        . ' focus-visible:ring-2 focus-visible:ring-ring">';

                    $html .= '<svg xmlns="http://www.w3.org/2000/svg"'
                        . ' width="16" height="16" viewBox="0 0 24 24"'
                        . ' fill="none" stroke="currentColor" stroke-width="2"'
                        . ' stroke-linecap="round" stroke-linejoin="round"'
                        . ' aria-hidden="true">'
                        . '<path d="M12 20h9"/>'
                        . '<path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/>'
                        . '</svg></button>';

                    $html .= '<button type="button"'
                        . ' data-action="calculation-base-toggle"'
                        . ' data-id="' . $base->id . '"'
                        . ' data-active="' . ($base->is_active ? '1' : '0') . '"'
                        . ' title="' . ($base->is_active ? 'Deactivate' : 'Activate') . ' calculation base"'
                        . ' aria-label="' . ($base->is_active ? 'Deactivate' : 'Activate') . ' calculation base"'
                        . ' class="inline-flex h-8 w-8 items-center justify-center rounded-md'
                        . ' text-muted-foreground transition-colors hover:bg-accent'
                        . ' hover:text-accent-foreground focus-visible:outline-none'
                        . ' focus-visible:ring-2 focus-visible:ring-ring">';

                    $html .= '<svg xmlns="http://www.w3.org/2000/svg"'
                        . ' width="16" height="16" viewBox="0 0 24 24"'
                        . ' fill="none" stroke="currentColor" stroke-width="2"'
                        . ' stroke-linecap="round" stroke-linejoin="round"'
                        . ' aria-hidden="true">'
                        . '<path d="M18.36 6.64a9 9 0 1 1-12.72 0"/>'
                        . '<path d="M12 2v10"/>'
                        . '</svg></button></div>';

                    return $html;
                }
            )
            ->rawColumns(['actions'])
            ->toJson();
    }

    public function store(Request $request): RedirectResponse
    {
        PayrollCalculationBase::create(
            $this->validatedData($request)
        );

        return back()->with(
            'success',
            'Calculation base created successfully.'
        );
    }

    public function update(
        Request $request,
        PayrollCalculationBase $calculationBase
    ): RedirectResponse {
        $calculationBase->update(
            $this->validatedData($request, $calculationBase)
        );

        return back()->with(
            'success',
            'Calculation base updated successfully.'
        );
    }

    public function toggle(
        PayrollCalculationBase $calculationBase
    ): RedirectResponse {
        $calculationBase->update([
            'is_active' => ! $calculationBase->is_active,
        ]);

        return back()->with(
            'success',
            $calculationBase->is_active
                ? 'Calculation base activated successfully.'
                : 'Calculation base deactivated successfully.'
        );
    }

    private function validatedData(
        Request $request,
        ?PayrollCalculationBase $calculationBase = null
    ): array {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],

            'code' => [
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('payroll_calculation_bases', 'code')
                    ->ignore($calculationBase?->id),
            ],

            'description' => ['nullable', 'string', 'max:5000'],

            'definition' => ['required', 'array'],

            
            'is_taxable' => ['required', 'boolean'],
            'is_pensionable' => ['required', 'boolean'],

            'is_active' => ['required', 'boolean'],

            'effective_from' => ['nullable', 'date'],

            'effective_to' => [
                'nullable',
                'date',
                'after_or_equal:effective_from',
            ],
        ]);
    }
}
