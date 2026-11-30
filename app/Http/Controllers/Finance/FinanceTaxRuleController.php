<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceTaxRule;
use App\Services\Finance\FinanceTaxRuleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FinanceTaxRuleController extends Controller
{
    public function __construct(
        private readonly FinanceTaxRuleService $taxRules,
    ) {}

    public function index(Request $request): Response
    {
        $today = now()->toDateString();
        $currentFy = FinanceFiscalYear::query()
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->first()
            ?? FinanceFiscalYear::query()->orderByDesc('starts_on')->first();

        $startsOn = trim((string) $request->query('starts_on', ''));
        $endsOn = trim((string) $request->query('ends_on', ''));

        if ($startsOn === '' || $endsOn === '') {
            $startsOn = $currentFy?->starts_on?->toDateString() ?? now()->startOfYear()->toDateString();
            $endsOn = $currentFy?->ends_on?->toDateString() ?? now()->endOfYear()->toDateString();
        }

        $taxPosition = $this->taxRules->computeTaxPosition($startsOn, $endsOn);

        $rules = FinanceTaxRule::query()
            ->with('glAccount:id,code,name')
            ->orderBy('tax_category')
            ->orderByDesc('effective_from')
            ->orderBy('code')
            ->get()
            ->map(fn (FinanceTaxRule $r): array => [
                'id' => $r->id,
                'code' => $r->code,
                'name' => $r->name,
                'tax_category' => $r->tax_category,
                'tax_category_label' => FinanceTaxRule::categories()[$r->tax_category] ?? $r->tax_category,
                'calculation_basis' => $r->calculation_basis,
                'calculation_basis_label' => FinanceTaxRule::calculationBases()[$r->calculation_basis] ?? $r->calculation_basis,
                'rate' => (float) $r->rate,
                'threshold_amount' => $r->threshold_amount !== null ? (float) $r->threshold_amount : null,
                'effective_from' => $r->effective_from->toDateString(),
                'effective_to' => $r->effective_to?->toDateString(),
                'gl_account_id' => $r->gl_account_id,
                'gl_account_label' => $r->glAccount ? "{$r->glAccount->code} — {$r->glAccount->name}" : null,
                'proclamation_ref' => $r->proclamation_ref,
                'is_active' => $r->is_active,
                'notes' => $r->notes,
            ])
            ->values();

        $glAccounts = FinanceAccount::query()
            ->active()
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (FinanceAccount $a): array => [
                'id' => $a->id,
                'label' => "{$a->code} — {$a->name}",
            ])
            ->values();

        return Inertia::render('finance/tax-rules/index', [
            'rules' => $rules,
            'taxPosition' => $taxPosition,
            'filters' => [
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ],
            'categories' => collect(FinanceTaxRule::categories())
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values(),
            'bases' => collect(FinanceTaxRule::calculationBases())
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values(),
            'glAccounts' => $glAccounts,
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRule($request);
        $validated['code'] = strtoupper(trim((string) $validated['code']));
        $validated['created_by'] = $request->user()->getKey();

        $rule = FinanceTaxRule::query()->create($validated);

        return back()->with('success', "Tax rule {$rule->code} created.");
    }

    public function update(Request $request, FinanceTaxRule $rule): RedirectResponse
    {
        $validated = $this->validateRule($request, $rule);
        $validated['code'] = strtoupper(trim((string) $validated['code']));

        $rule->update($validated);

        return back()->with('success', "Tax rule {$rule->code} updated.");
    }

    public function toggleActive(FinanceTaxRule $rule): RedirectResponse
    {
        $rule->update(['is_active' => ! $rule->is_active]);

        return back()->with('success', "Tax rule {$rule->code} ".($rule->is_active ? 'activated' : 'deactivated').'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateRule(Request $request, ?FinanceTaxRule $rule = null): array
    {
        return $request->validate([
            'code' => [
                'required',
                'string',
                'max:60',
                Rule::unique('finance_tax_rules', 'code')->ignore($rule?->id),
            ],
            'name' => ['required', 'string', 'max:200'],
            'tax_category' => ['required', 'string', Rule::in(array_keys(FinanceTaxRule::categories()))],
            'calculation_basis' => ['required', 'string', Rule::in(array_keys(FinanceTaxRule::calculationBases()))],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'threshold_amount' => ['nullable', 'numeric', 'min:0'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'gl_account_id' => ['nullable', 'integer', 'exists:finance_accounts,id'],
            'proclamation_ref' => ['nullable', 'string', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
