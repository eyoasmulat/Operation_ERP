<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\StoreProductRequest;
use App\Http\Requests\Crm\UpdateProductRequest;
use App\Models\ContractedService;
use App\Models\Lookup;
use App\Models\OpportunityLineItem;
use App\Models\Product;
use App\Support\CrmOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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

        return Inertia::render('crm/products/index', [
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'currencies' => CrmOptions::currencies(),
            'defaultCurrency' => CrmOptions::defaultCurrency(),
            'types' => $this->productTypes(),
            'can' => [
                'manage' => $user->can('crm_settings.manage') || $user->can('system_settings.update'),
            ],
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['currency'] = $data['currency'] ?? CrmOptions::defaultCurrency();
        $data['is_active'] = $request->boolean('is_active', true);

        $product = Product::query()->create($data);

        return back()->with('success', "Product '{$product->name}' created.");
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', $product->is_active);

        $product->update($data);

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
}
