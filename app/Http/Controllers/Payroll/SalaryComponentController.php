<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Access\AccessController;
use App\Models\ComponentName;
use App\Models\SalaryComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class SalaryComponentController extends AccessController
{
    private const TYPES = [
        'earning',
        'deduction',
        'employer_contribution',
    ];

    private const CALCULATION_TYPES = [
        'fixed',
        'percentage',
    ];

    private const CURRENCIES = [
        'ETB',
        'USD',
        'EUR',
        'GBP',
        'KES',
        'AED',
    ];

    
    public function index(Request $request): Response
    {
        $components = SalaryComponent::query()
            ->with('componentName')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $componentNames = ComponentName::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'code',
                'is_active',
            ]);

        return Inertia::render(
            'hr/payroll/salary-components/index',
            [
                'components' => $components,

                // Master records used by the component dropdown.
                'componentNames' => $componentNames,

                'types' => self::TYPES,
                'calculationTypes' => self::CALCULATION_TYPES,
                'currencies' => self::CURRENCIES,

                'can' => [
                    'manage' => $request->user()
                        ->can('payroll.manage_components'),
                ],
            ]
        );
    }

    
    public function data(Request $request): JsonResponse
    {
        $query = SalaryComponent::query()
            ->select('salary_components.*')
            ->with('componentName')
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
                'type',
                fn (SalaryComponent $component): string =>
                    ucwords(str_replace('_', ' ', $component->type))
            )
            ->editColumn(
                'calculation_type',
                fn (SalaryComponent $component): string =>
                    ucfirst($component->calculation_type)
            )
            ->editColumn(
                'default_amount',
                fn (SalaryComponent $component): string =>
                    number_format((float) $component->default_amount, 2)
            )
            ->editColumn(
                'default_percentage',
                fn (SalaryComponent $component): string =>
                    $component->default_percentage !== null
                        ? number_format(
                            (float) $component->default_percentage,
                            2
                        ) . '%'
                        : '—'
            )
            ->editColumn(
                'is_active',
                fn (SalaryComponent $component): string =>
                    $component->is_active ? 'Active' : 'Inactive'
            )
            ->addColumn(
                'actions',
                function (SalaryComponent $component) use ($canManage): string {
                    if (! $canManage) {
                        return '<span class="text-muted-foreground">—</span>';
                    }

                    $attributes = [
                        'data-action' => 'component-edit',
                        'data-id' => $component->id,

                        // Master record reference.
                        'data-component-name-id' =>
                            $component->component_name_id ?? '',

                        'data-name' => $component->name,
                        'data-code' => $component->code,
                        'data-type' => $component->type,
                        'data-calculation-type' =>
                            $component->calculation_type,
                        'data-default-amount' =>
                            $component->default_amount,
                        'data-default-percentage' =>
                            $component->default_percentage ?? '',
                        'data-currency-code' =>
                            $component->currency_code,
                        'data-is-taxable' =>
                            $component->is_taxable ? '1' : '0',
                        'data-is-pensionable' =>
                            $component->is_pensionable ? '1' : '0',
                        'data-is-active' =>
                            $component->is_active ? '1' : '0',
                        'data-description' =>
                            $component->description ?? '',
                    ];

                    $htmlAttributes = '';

                    foreach ($attributes as $name => $value) {
                        $htmlAttributes .= ' '
                            . $name
                            . '="'
                            . e((string) $value)
                            . '"';
                    }

                    $html = '<div class="flex items-center justify-end gap-1">';

                    // Edit button.
                    $html .= '<button type="button"'
                        . $htmlAttributes
                        . ' title="Edit salary component"'
                        . ' aria-label="Edit salary component"'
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
                        . '</svg>';

                    $html .= '</button>';

                    // Activate / deactivate button.
                    $html .= '<button type="button"'
                        . ' data-action="component-toggle"'
                        . ' data-id="' . $component->id . '"'
                        . ' data-active="' . ($component->is_active ? '1' : '0') . '"'
                        . ' title="' . ($component->is_active ? 'Deactivate' : 'Activate') . ' component"'
                        . ' aria-label="' . ($component->is_active ? 'Deactivate' : 'Activate') . ' component"'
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
                        . '</svg>';

                    $html .= '</button></div>';

                    return $html;
                }
            )
            ->rawColumns(['actions'])
            ->toJson();
    }

    
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedComponentData($request);

        SalaryComponent::create($data);

        return back()->with(
            'success',
            'Salary component created successfully.'
        );
    }

    
    public function update(
        Request $request,
        SalaryComponent $component
    ): RedirectResponse {
        $data = $this->validatedComponentData(
            $request,
            $component
        );

        $component->update($data);

        return back()->with(
            'success',
            'Salary component updated successfully.'
        );
    }

    
    public function toggle(SalaryComponent $component): RedirectResponse
    {
        $component->update([
            'is_active' => ! $component->is_active,
        ]);

        return back()->with(
            'success',
            $component->is_active
                ? 'Salary component activated successfully.'
                : 'Salary component deactivated successfully.'
        );
    }

    
    private function validatedComponentData(
        Request $request,
        ?SalaryComponent $component = null
    ): array {
        $data = $request->validate([
            'component_name_id' => [
                'required',
                'integer',
                Rule::exists('component_names', 'id'),
            ],

            'type' => [
                'required',
                Rule::in(self::TYPES),
            ],

            'calculation_type' => [
                'required',
                Rule::in(self::CALCULATION_TYPES),
            ],

            'default_amount' => [
                'nullable',
                'numeric',
                'min:0',
                'max:999999999999.99',
                'required_if:calculation_type,fixed',
            ],

            'default_percentage' => [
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

            'is_taxable' => [
                'required',
                'boolean',
            ],

            'is_pensionable' => [
                'required',
                'boolean',
            ],

            'is_active' => [
                'required',
                'boolean',
            ],

            'description' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        $masterComponent = ComponentName::query()
            ->findOrFail($data['component_name_id']);

        
        $data['name'] = $masterComponent->name;
        $data['code'] = $masterComponent->code;

        if ($data['calculation_type'] === 'fixed') {
            $data['default_percentage'] = null;
        } else {
            $data['default_amount'] = 0;
        }

        return $data;
    }
}
