<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\AccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceAccountRequest;
use App\Models\FinanceAccount;
use App\Services\Finance\FinanceConfigurationService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class FinanceAccountController extends Controller
{
    public function __construct(
        private readonly FinanceConfigurationService $finance,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        return Inertia::render('finance/accounts/index', [
            'account_types' => array_map(
                fn (AccountType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'normal_balance' => $type->normalBalance(),
                ],
                AccountType::cases(),
            ),
            'parent_options' => FinanceAccount::query()
                ->active()
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'type'])
                ->map(fn (FinanceAccount $a): array => [
                    'id' => $a->id,
                    'label' => "{$a->code} — {$a->name}",
                    'type' => $a->type->value,
                ])
                ->all(),
            'system_role_options' => array_values(array_map(
                static fn (string $role): array => [
                    'value' => $role,
                    'label' => str($role)->replace('_', ' ')->title()->toString(),
                ],
                config('finance.tax_summary_roles', []),
            )),
            'can' => [
                'create' => $actor->can('create', FinanceAccount::class),
                'update' => $actor->can('finance_accounts.update'),
                'deactivate' => $actor->can('finance_accounts.deactivate'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $request->user();
        $canUpdate = $actor->can('finance_accounts.update');
        $canDeactivate = $actor->can('finance_accounts.deactivate');

        $query = FinanceAccount::query()
            ->with('parent:id,code,name')
            ->when($request->filled('type'), fn ($q) => $q->where('type', (string) $request->query('type')))
            ->orderBy('code');

        return DataTables::eloquent($query)
            ->editColumn('code', fn (FinanceAccount $a): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($a->code).'</span>')
            ->editColumn('name', fn (FinanceAccount $a): string => '<span class="font-semibold text-foreground">'.e($a->name).'</span>'
                .($a->is_system ? ' <span class="ml-1.5 inline-flex rounded bg-secondary px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground">System</span>' : '')
                .($a->is_cash_account ? ' <span class="ml-1.5 inline-flex rounded border border-emerald-300 bg-emerald-100 px-1.5 py-0.5 text-[11px] font-semibold text-emerald-900">Cash / Bank</span>' : '')
                .($a->system_role ? ' <span class="ml-1.5 inline-flex rounded border border-blue-300 bg-blue-100 px-1.5 py-0.5 text-[11px] font-semibold text-blue-900">Tax role: '.e(str($a->system_role)->replace('_', ' ')->title()).'</span>' : ''))
            ->editColumn('type', fn (FinanceAccount $a): string => DataTableHtml::badge($a->type->label(), match ($a->type) {
                AccountType::Asset => 'blue',
                AccountType::Liability => 'amber',
                AccountType::Equity => 'purple',
                AccountType::Revenue => 'green',
                AccountType::Expense => 'red',
            }))
            ->addColumn('parent_name', fn (FinanceAccount $a): string => $a->parent !== null
                ? '<span class="text-xs text-muted-foreground">'.e("{$a->parent->code} — {$a->parent->name}").'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->editColumn('normal_balance', fn (FinanceAccount $a): string => '<span class="text-xs uppercase text-muted-foreground">'.e($a->normal_balance).'</span>')
            ->addColumn('status', fn (FinanceAccount $a): string => DataTableHtml::badge($a->is_active ? 'Active' : 'Inactive', $a->is_active ? 'green' : 'slate'))
            ->addColumn('actions', function (FinanceAccount $a) use ($canUpdate, $canDeactivate): string {
                $buttons = [];

                $payload = [
                    'id' => $a->id,
                    'code' => $a->code,
                    'name' => $a->name,
                    'type' => $a->type->value,
                    'parent-id' => $a->parent_id ? (string) $a->parent_id : '',
                    'currency' => $a->currency,
                    'description' => $a->description ?? '',
                    'is-system' => $a->is_system ? '1' : '0',
                    'is-cash-account' => $a->is_cash_account ? '1' : '0',
                    'system-role' => $a->system_role ?? '',
                ];

                if ($canUpdate) {
                    $buttons[] = DataTableHtml::editAction('edit-account', 'Edit account', $payload);
                }

                if ($canDeactivate && ! $a->is_system) {
                    $buttons[] = $a->is_active
                        ? DataTableHtml::archiveAction('deactivate-account', 'Deactivate account', ['id' => $a->id, 'name' => $a->name])
                        : DataTableHtml::restoreAction('activate-account', 'Activate account', ['id' => $a->id, 'name' => $a->name]);
                }

                return $buttons === [] ? '' : DataTableHtml::actions($buttons);
            })
            ->rawColumns(['code', 'name', 'type', 'parent_name', 'normal_balance', 'status', 'actions'])
            ->only(['code', 'name', 'type', 'parent_name', 'normal_balance', 'currency', 'status', 'actions'])
            ->toJson();
    }

    public function store(FinanceAccountRequest $request): RedirectResponse
    {
        $this->finance->createAccount($request->validated(), $request->user());

        return back()->with('status', 'Account created.');
    }

    public function update(FinanceAccountRequest $request, FinanceAccount $account): RedirectResponse
    {
        $this->finance->updateAccount($account, $request->validated(), $request->user());

        return back()->with('status', 'Account updated.');
    }

    public function deactivate(FinanceAccount $account): RedirectResponse
    {
        $this->finance->setAccountActive($account, false);

        return back()->with('status', 'Account deactivated.');
    }

    public function activate(FinanceAccount $account): RedirectResponse
    {
        $this->finance->setAccountActive($account, true);

        return back()->with('status', 'Account activated.');
    }
}
