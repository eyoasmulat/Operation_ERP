<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\StoreProductRequest;
use App\Http\Requests\Crm\UpdateProductRequest;
use App\Models\ContractedService;
use App\Models\Lookup;
use App\Models\OpportunityLineItem;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Support\CrmOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.view') || $user->can('crm_opportunities.view')), 403);

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');

        $products = Product::query()
            ->with('plans')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'description' => $p->description,
                'type' => $p->type,
                'unit_price' => $p->unit_price !== null ? (float) $p->unit_price : null,
                'currency' => $p->currency ?: CrmOptions::defaultCurrency(),
                'is_active' => (bool) $p->is_active,
                'plans' => $p->plans->map(fn (ProductPlan $plan): array => [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'code' => $plan->code,
                    'billing_cycle' => $plan->billing_cycle,
                    'unit_price' => (float) $plan->unit_price,
                    'currency' => $plan->currency ?: ($p->currency ?: CrmOptions::defaultCurrency()),
                    'description' => $plan->description,
                    'is_active' => (bool) $plan->is_active,
                    'sort_order' => $plan->sort_order,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('crm/products/index', [
            'products' => $products,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'currencies' => CrmOptions::currencies(),
            'defaultCurrency' => CrmOptions::defaultCurrency(),
            'types' => $this->productTypes(),
            'tiers' => $this->productTiers(),
            'can' => [
                'manage' => $user->can('crm_settings.manage') || $user->can('system_settings.update'),
            ],
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $plans = $data['plans'] ?? [];
        unset($data['plans']);

        $data['currency'] = $data['currency'] ?? CrmOptions::defaultCurrency();
        $data['is_active'] = $request->boolean('is_active', true);

        $product = DB::transaction(function () use ($data, $plans): Product {
            $product = Product::query()->create($data);

            $seenNames = [];
            foreach (array_values($plans) as $index => $plan) {
                $name = trim((string) ($plan['name'] ?? ''));
                if ($name === '' || in_array(strtolower($name), $seenNames, true)) {
                    continue;
                }
                $seenNames[] = strtolower($name);

                $product->plans()->create([
                    'name' => $name,
                    'code' => isset($plan['code']) && trim((string) $plan['code']) !== '' ? strtoupper(trim((string) $plan['code'])) : null,
                    'billing_cycle' => $plan['billing_cycle'] ?? 'monthly',
                    'unit_price' => round((float) ($plan['unit_price'] ?? 0), 2),
                    'currency' => strtoupper(trim((string) ($plan['currency'] ?? $product->currency ?? CrmOptions::defaultCurrency()))),
                    'description' => isset($plan['description']) && trim((string) $plan['description']) !== '' ? trim((string) $plan['description']) : null,
                    'is_active' => true,
                    'sort_order' => $index,
                ]);
            }

            return $product;
        });

        return back()->with('success', "Product '{$product->name}' created.");
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();
        $hasPlansKey = array_key_exists('plans', $data);
        $plans = $data['plans'] ?? [];
        unset($data['plans']);

        $data['is_active'] = $request->boolean('is_active', $product->is_active);

        DB::transaction(function () use ($product, $data, $hasPlansKey, $plans): void {
            $product->update($data);

            if (! $hasPlansKey) {
                return;
            }

            $keptIds = [];
            $seenNames = [];

            foreach (array_values($plans) as $index => $planData) {
                $name = trim((string) ($planData['name'] ?? ''));
                if ($name === '' || in_array(strtolower($name), $seenNames, true)) {
                    continue;
                }
                $seenNames[] = strtolower($name);

                $payload = [
                    'name' => $name,
                    'code' => isset($planData['code']) && trim((string) $planData['code']) !== '' ? strtoupper(trim((string) $planData['code'])) : null,
                    'billing_cycle' => $planData['billing_cycle'] ?? 'monthly',
                    'unit_price' => round((float) ($planData['unit_price'] ?? 0), 2),
                    'currency' => strtoupper(trim((string) ($planData['currency'] ?? $product->currency ?? CrmOptions::defaultCurrency()))),
                    'description' => isset($planData['description']) && trim((string) $planData['description']) !== '' ? trim((string) $planData['description']) : null,
                    'is_active' => true,
                    'sort_order' => $index,
                ];

                $existing = ! empty($planData['id'])
                    ? $product->plans()->where('id', (int) $planData['id'])->first()
                    : $product->plans()->where('name', $name)->first();

                if ($existing !== null) {
                    $existing->update($payload);
                    $keptIds[] = $existing->id;
                } else {
                    $created = $product->plans()->create($payload);
                    $keptIds[] = $created->id;
                }
            }

            // Remove or deactivate plans omitted from the edited list
            $product->plans()
                ->when($keptIds !== [], fn ($q) => $q->whereNotIn('id', $keptIds))
                ->get()
                ->each(function (ProductPlan $removed): void {
                    $referenced = ContractedService::query()->where('product_plan_id', $removed->id)->exists()
                        || OpportunityLineItem::query()->where('product_plan_id', $removed->id)->exists();

                    if ($referenced) {
                        $removed->update(['is_active' => false]);
                    } else {
                        $removed->delete();
                    }
                });
        });

        return back()->with('success', "Product '{$product->name}' updated.");
    }

    public function toggle(Request $request, Product $product): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.manage') || $user->can('system_settings.update')), 403);

        $product->is_active = ! $product->is_active;
        $product->save();

        $status = $product->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Product '{$product->name}' {$status}.");
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.manage') || $user->can('system_settings.update')), 403);

        $lineItemsCount = OpportunityLineItem::query()->where('product_id', $product->id)->count();
        $servicesCount = ContractedService::query()->where('product_id', $product->id)->count();

        if ($lineItemsCount > 0 || $servicesCount > 0) {
            $total = $lineItemsCount + $servicesCount;
            throw ValidationException::withMessages([
                'product' => "Cannot delete product '{$product->name}' because {$total} opportunity line item(s) or contracted service(s) reference it. Deactivate it instead.",
            ]);
        }

        $name = $product->name;
        $product->delete();

        return back()->with('success', "Product '{$name}' deleted.");
    }

    public function plans(Request $request, Product $product): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.view') || $user->can('crm_opportunities.view') || $user->can('crm_customers.view')), 403);

        return response()->json([
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'currency' => $product->currency ?: CrmOptions::defaultCurrency(),
            ],
            'plans' => $product->plans()->get()->map(fn (ProductPlan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'code' => $plan->code,
                'billing_cycle' => $plan->billing_cycle,
                'unit_price' => (float) $plan->unit_price,
                'currency' => $plan->currency,
                'description' => $plan->description,
                'is_active' => $plan->is_active,
                'sort_order' => $plan->sort_order,
            ])->all(),
        ]);
    }

    public function storePlan(Request $request, Product $product): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.manage') || $user->can('system_settings.update')), 403);

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('product_plans', 'name')->where('product_id', $product->id),
            ],
            'code' => ['nullable', 'string', 'max:40'],
            'billing_cycle' => ['required', Rule::in(ProductPlan::BILLING_CYCLES)],
            'unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'currency' => ['nullable', 'string', 'size:3'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $product->plans()->create([
            'name' => trim((string) $data['name']),
            'code' => isset($data['code']) && trim((string) $data['code']) !== '' ? strtoupper(trim((string) $data['code'])) : null,
            'billing_cycle' => $data['billing_cycle'],
            'unit_price' => round((float) $data['unit_price'], 2),
            'currency' => strtoupper(trim((string) ($data['currency'] ?? $product->currency ?? CrmOptions::defaultCurrency()))),
            'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
            'is_active' => $request->boolean('is_active', true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return back()->with('success', "Tier '{$data['name']}' added to '{$product->name}'.");
    }

    public function updatePlan(Request $request, Product $product, ProductPlan $plan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.manage') || $user->can('system_settings.update')), 403);
        abort_unless((int) $plan->product_id === (int) $product->id, 404);

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('product_plans', 'name')
                    ->where('product_id', $product->id)
                    ->ignore($plan->id),
            ],
            'code' => ['nullable', 'string', 'max:40'],
            'billing_cycle' => ['required', Rule::in(ProductPlan::BILLING_CYCLES)],
            'unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'currency' => ['nullable', 'string', 'size:3'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $plan->update([
            'name' => trim((string) $data['name']),
            'code' => isset($data['code']) && trim((string) $data['code']) !== '' ? strtoupper(trim((string) $data['code'])) : null,
            'billing_cycle' => $data['billing_cycle'],
            'unit_price' => round((float) $data['unit_price'], 2),
            'currency' => strtoupper(trim((string) ($data['currency'] ?? $plan->currency ?? CrmOptions::defaultCurrency()))),
            'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
            'is_active' => $request->boolean('is_active', $plan->is_active),
            'sort_order' => (int) ($data['sort_order'] ?? $plan->sort_order),
        ]);

        return back()->with('success', "Tier '{$plan->name}' updated.");
    }

    public function destroyPlan(Request $request, Product $product, ProductPlan $plan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.manage') || $user->can('system_settings.update')), 403);
        abort_unless((int) $plan->product_id === (int) $product->id, 404);

        $inUse = ContractedService::query()->where('product_plan_id', $plan->id)->exists();
        if ($inUse) {
            throw ValidationException::withMessages([
                'plan' => "Cannot delete tier '{$plan->name}' because active/historical customer services reference it. Deactivate it instead.",
            ]);
        }

        $name = $plan->name;
        $plan->delete();

        return back()->with('success', "Tier '{$name}' removed.");
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function productTypes(): array
    {
        if (Schema::hasTable('lookups')) {
            $types = Lookup::query()
                ->where('type', 'product_types')
                ->where('is_active', true)
                ->orderBy('position')
                ->get(['code', 'name']);

            if ($types->isNotEmpty()) {
                return $types->map(fn ($t) => ['value' => $t->code, 'label' => $t->name])->values()->all();
            }
        }

        return [
            ['value' => 'service', 'label' => 'Service'],
            ['value' => 'subscription', 'label' => 'Subscription'],
            ['value' => 'physical', 'label' => 'Physical Product'],
            ['value' => 'license', 'label' => 'License'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function productTiers(): array
    {
        if (! Schema::hasTable('lookups')) {
            return [];
        }

        return Lookup::query()
            ->where('type', 'product_tiers')
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('name')
            ->get(['code', 'name'])
            ->map(fn ($t): array => ['value' => $t->code, 'label' => $t->name])
            ->values()
            ->all();
    }
}
