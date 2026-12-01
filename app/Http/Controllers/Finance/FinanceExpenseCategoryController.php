<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\AccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceExpenseCategoryRequest;
use App\Models\FinanceAccount;
use App\Models\FinanceExpenseCategory;
use App\Services\Finance\FinanceConfigurationService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class FinanceExpenseCategoryController extends Controller
{
    public function __construct(
        private readonly FinanceConfigurationService $finance,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('finance/expense-categories/index', [
            'expense_accounts' => FinanceAccount::query()
                ->active()
                ->where('type', AccountType::Expense->value)
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => ['id' => $a->id, 'label' => "{$a->code} — {$a->name}"])
                ->all(),
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $canManage = $request->user()->can('finance_settings.manage');

        $query = FinanceExpenseCategory::query()
            ->with('defaultAccount:id,code,name')
            ->orderBy('code');

        return DataTables::eloquent($query)
            ->editColumn('code', fn (FinanceExpenseCategory $c): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($c->code).'</span>')
            ->editColumn('name', fn (FinanceExpenseCategory $c): string => '<span class="font-semibold text-foreground">'.e($c->name).'</span>'
                .($c->description ? '<div class="text-xs text-muted-foreground">'.e($c->description).'</div>' : ''))
            ->addColumn('default_account_label', fn (FinanceExpenseCategory $c): string => $c->defaultAccount !== null
                ? '<span class="font-mono text-xs text-muted-foreground">'.e("{$c->defaultAccount->code} — {$c->defaultAccount->name}").'</span>'
                : '<span class="text-xs text-muted-foreground">5000 — Default</span>')
            ->addColumn('status', fn (FinanceExpenseCategory $c): string => DataTableHtml::badge($c->is_active ? 'Active' : 'Inactive', $c->is_active ? 'green' : 'slate'))
            ->addColumn('actions', function (FinanceExpenseCategory $c) use ($canManage): string {
                if (! $canManage) {
                    return '';
                }

                $payload = json_encode([
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                    'default_account_id' => $c->default_account_id,
                    'description' => $c->description ?? '',
                    'is_active' => $c->is_active,
                ], JSON_THROW_ON_ERROR);

                $buttons = [
                    DataTableHtml::editAction('edit', 'Edit category', ['row' => $payload]),
                ];

                if ($c->is_active) {
                    $buttons[] = DataTableHtml::deactivateAction(['id' => $c->id], 'Deactivate category');
                } else {
                    $buttons[] = DataTableHtml::activateAction(['id' => $c->id], 'Activate category');
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['code', 'name', 'default_account_label', 'status', 'actions'])
            ->only(['code', 'name', 'default_account_label', 'status', 'actions'])
            ->toJson();
    }

    public function store(FinanceExpenseCategoryRequest $request): RedirectResponse
    {
        $category = $this->finance->createExpenseCategory($request->validated(), $request->user());

        return back()->with('status', "Expense category {$category->code} — {$category->name} created.");
    }

    public function update(FinanceExpenseCategoryRequest $request, FinanceExpenseCategory $expenseCategory): RedirectResponse
    {
        $updated = $this->finance->updateExpenseCategory($expenseCategory, $request->validated());

        return back()->with('status', "Expense category {$updated->code} — {$updated->name} updated.");
    }

    public function deactivate(FinanceExpenseCategory $expenseCategory): RedirectResponse
    {
        $this->finance->setExpenseCategoryActive($expenseCategory, false);

        return back()->with('status', "Expense category {$expenseCategory->code} deactivated.");
    }

    public function activate(FinanceExpenseCategory $expenseCategory): RedirectResponse
    {
        $this->finance->setExpenseCategoryActive($expenseCategory, true);

        return back()->with('status', "Expense category {$expenseCategory->code} activated.");
    }
}
