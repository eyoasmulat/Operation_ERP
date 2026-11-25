<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\ProductTableFilterRequest;
use App\Models\Product;
use App\Services\Crm\ProductTableQuery;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class ProductTableController extends Controller
{
    public function __invoke(ProductTableFilterRequest $request, ProductTableQuery $tableQuery): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.view') || $user->can('crm_opportunities.view')), 403);

        $filters = $request->filters();
        $query = $tableQuery->baseQuery($user)->withCount('plans');
        $query = $tableQuery->applyFilters($query, $filters);
        $canManage = $user->can('crm_settings.manage') || $user->can('system_settings.update');

        return DataTables::eloquent($query)
            ->filter(function ($q) use ($tableQuery, $request): void {
                $search = $request->input('search.value');
                if (! is_string($search) || $search === '') {
                    $search = is_string($request->input('search')) ? $request->input('search') : '';
                }

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($search !== '' && ! $request->has('columns')) {
                    $tableQuery->applySearch($q, $search);
                }
            }, true)
            ->addColumn('name', function (Product $p): string {
                $sku = $p->sku ? '<span class="font-mono text-xs text-muted-foreground">'.e($p->sku).'</span>' : '';
                $desc = $p->description ? '<span class="line-clamp-1 text-xs text-muted-foreground">'.e($p->description).'</span>' : '';

                return '<div class="flex flex-col">'
                    .'<span class="font-semibold text-foreground">'.e($p->name).'</span>'
                    .$sku
                    .$desc
                    .'</div>';
            })
            ->editColumn('type', function (Product $p): string {
                $type = $p->type ?: 'service';
                $tone = StatusTones::for('product_type', $type);

                return DataTableHtml::badge(StatusTones::humanize($type), $tone ?: 'slate');
            })
            ->addColumn('price', function (Product $p): string {
                $plansBadge = $p->plans_count > 0
                    ? '<span class="block text-[11px] font-medium text-primary">'.e((string) $p->plans_count).' tier(s)</span>'
                    : '';

                if ($p->unit_price === null) {
                    return $plansBadge !== '' ? $plansBadge : '<span class="text-muted-foreground">—</span>';
                }

                $curr = e($p->currency ?: 'USD');
                $price = number_format((float) $p->unit_price, 2);

                return '<span class="font-medium text-foreground">'.$curr.' '.$price.'</span>'.$plansBadge;
            })
            ->editColumn('status', function (Product $p): string {
                return $p->is_active
                    ? DataTableHtml::badge('Active', 'emerald')
                    : DataTableHtml::badge('Inactive', 'slate');
            })
            ->addColumn('actions', function (Product $p) use ($canManage): string {
                if (! $canManage) {
                    return '';
                }

                $plansBtn = '<button type="button" data-action="plans" '
                    .'data-id="'.e((string) $p->id).'" '
                    .'data-name="'.e($p->name).'" '
                    .'data-currency="'.e($p->currency ?: 'ETB').'" '
                    .'class="rounded-lg p-1.5 text-[#0057C6] hover:bg-[#E8F1FF] transition" title="Tiers &amp; Pricing">'
                    .'<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>'
                    .'</button>';

                $editBtn = '<button type="button" data-action="edit" '
                    .'data-id="'.e((string) $p->id).'" '
                    .'data-name="'.e($p->name).'" '
                    .'data-sku="'.e($p->sku ?: '').'" '
                    .'data-description="'.e($p->description ?: '').'" '
                    .'data-type="'.e($p->type ?: '').'" '
                    .'data-unit-price="'.e((string) ($p->unit_price ?? '')).'" '
                    .'data-currency="'.e($p->currency ?: 'USD').'" '
                    .'data-is-active="'.($p->is_active ? '1' : '0').'" '
                    .'class="rounded-lg p-1.5 text-muted-foreground hover:bg-secondary hover:text-foreground transition" title="Edit">'
                    .'<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>'
                    .'</button>';

                $toggleTone = $p->is_active ? 'text-muted-foreground hover:text-destructive' : 'text-primary';
                $toggleBtn = '<button type="button" data-action="toggle" data-id="'.e((string) $p->id).'" '
                    .'class="rounded-lg p-1.5 '.$toggleTone.' transition" title="'.($p->is_active ? 'Deactivate' : 'Activate').'">'
                    .'<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.77.04"/></svg>'
                    .'</button>';

                $deleteBtn = '<button type="button" data-action="delete" data-id="'.e((string) $p->id).'" data-name="'.e($p->name).'" '
                    .'class="rounded-lg p-1.5 text-muted-foreground hover:text-destructive transition" title="Delete">'
                    .'<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>'
                    .'</button>';

                return '<div class="flex items-center justify-end gap-1">'.$plansBtn.$editBtn.$toggleBtn.$deleteBtn.'</div>';
            })
            ->orderColumn('name', 'name $1')
            ->orderColumn('type', 'type $1')
            ->orderColumn('price', 'unit_price $1')
            ->orderColumn('status', 'is_active $1')
            ->rawColumns(['name', 'type', 'price', 'status', 'actions'])
            ->only(['name', 'type', 'price', 'status', 'actions'])
            ->toJson();
    }
}
