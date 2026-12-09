<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Access\AccessController;
use App\Models\ComponentName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class ComponentNameController extends AccessController
{
    
    public function index(): Response
    {
        return Inertia::render(
            'hr/payroll/component-names/index',
            [
                'componentNames' => ComponentName::query()
                    ->orderBy('name')
                    ->paginate(15)
                    ->withQueryString(),

                'can' => [
                    'manage' => request()->user()
                        ->can('payroll.manage_components'),
                ],
            ]
        );
    }

    
    public function data(Request $request): JsonResponse
    {
        $query = ComponentName::query()
            ->select([
                'component_names.id',
                'component_names.name',
                'component_names.code',
                'component_names.description',
                'component_names.is_active',
            ]);

        
        $status = $request->input('status', 'all');

        if ($status === 'active') {
            $query->where('component_names.is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('component_names.is_active', false);
        }

        return DataTables::eloquent($query)

            
            ->filterColumn('name', function ($query, $keyword) {
                $query->where(
                    'component_names.name',
                    'like',
                    "%{$keyword}%"
                );
            })

           
            ->filterColumn('code', function ($query, $keyword) {
                $query->where(
                    'component_names.code',
                    'like',
                    "%{$keyword}%"
                );
            })

            
            ->editColumn(
                'is_active',
                function (ComponentName $componentName) {
                    return $componentName->is_active
                        ? 'Active'
                        : 'Inactive';
                }
            )

            
            ->addColumn(
                'actions',
                function (ComponentName $componentName) use ($request) {
                    if (
                        ! $request->user()
                            ->can('payroll.manage_components')
                    ) {
                        return '';
                    }

                    $id = $componentName->id;
                    $name = e($componentName->name);
                    $code = e($componentName->code);
                    $description = e(
                        $componentName->description ?? ''
                    );

                    $active = $componentName->is_active ? '1' : '0';

                    $edit = '
                        <button
                            type="button"
                            data-action="component-name-edit"
                            data-id="' . $id . '"
                            data-name="' . $name . '"
                            data-code="' . $code . '"
                            data-description="' . $description . '"
                            data-is-active="' . $active . '"
                            title="Edit component name"
                            aria-label="Edit component name"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                width="16"
                                height="16"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            >
                                <path d="M12 20h9"/>
                                <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/>
                            </svg>
                        </button>
                    ';

                    $toggleTitle = $componentName->is_active
                        ? 'Deactivate component name'
                        : 'Activate component name';

                    $toggle = '
                        <button
                            type="button"
                            data-action="component-name-toggle"
                            data-id="' . $id . '"
                            data-active="' . $active . '"
                            title="' . $toggleTitle . '"
                            aria-label="' . $toggleTitle . '"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                width="16"
                                height="16"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            >
                                <path d="M12 2v10"/>
                                <path d="M18.4 6.6a9 9 0 1 1-12.8 0"/>
                            </svg>
                        </button>
                    ';

                    return '
                        <div class="flex items-center justify-end gap-1">
                            ' . $edit . $toggle . '
                        </div>
                    ';
                }
            )

           
            ->rawColumns([
                'actions',
            ])

            ->toJson();
    }

    
    public function store(Request $request): RedirectResponse
    {
        ComponentName::create(
            $this->validatedData($request)
        );

        return back()->with(
            'success',
            'Component name and code created successfully.'
        );
    }

    
    public function update(
        Request $request,
        ComponentName $componentName
    ): RedirectResponse {
        $componentName->update(
            $this->validatedData($request, $componentName)
        );

       
        $componentName->salaryComponents()->update([
            'name' => $componentName->name,
            'code' => $componentName->code,
        ]);

        return back()->with(
            'success',
            'Component name and code updated successfully.'
        );
    }

    
    public function toggle(
        ComponentName $componentName
    ): RedirectResponse {
       
        if (
            $componentName->is_active &&
            $componentName->salaryComponents()
                ->where('is_active', true)
                ->exists()
        ) {
            return back()->with(
                'error',
                'Deactivate or reassign active salary components first.'
            );
        }

        $componentName->update([
            'is_active' => ! $componentName->is_active,
        ]);

        return back()->with(
            'success',
            'Component name status updated successfully.'
        );
    }

    
    private function validatedData(
        Request $request,
        ?ComponentName $componentName = null
    ): array {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('component_names', 'code')
                    ->ignore($componentName?->id),
            ],

            'description' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        $data['name'] = trim($data['name']);
        $data['code'] = strtoupper(trim($data['code']));

        return $data;
    }
}
