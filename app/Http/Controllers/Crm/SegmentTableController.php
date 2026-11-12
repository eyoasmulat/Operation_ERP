<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\SegmentTableFilterRequest;
use App\Models\CrmSegment;
use App\Services\Crm\SegmentEvaluationService;
use App\Services\Crm\SegmentTableQuery;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class SegmentTableController extends Controller
{
    public function __invoke(
        SegmentTableFilterRequest $request,
        SegmentTableQuery $tableQuery,
        SegmentEvaluationService $evaluationService
    ): JsonResponse {
        $this->authorize('viewAny', CrmSegment::class);

        $user = $request->user();
        $filters = $request->filters();
        $query = $tableQuery->baseQuery($user);
        $query = $tableQuery->applyFilters($query, $filters);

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
            ->addColumn('name', function (CrmSegment $s): string {
                $desc = $s->description ? '<span class="text-xs text-muted-foreground line-clamp-1">'.e($s->description).'</span>' : '';

                return '<div class="flex flex-col">'
                    .'<span class="font-bold text-[#0A1F44]">'.e($s->name).'</span>'
                    .$desc
                    .'</div>';
            })
            ->editColumn('entity_type', function (CrmSegment $s): string {
                $tone = match ($s->entity_type) {
                    'lead' => 'amber',
                    'contact' => 'emerald',
                    'customer' => 'blue',
                    'organization' => 'purple',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst($s->entity_type), $tone);
            })
            ->editColumn('segment_type', function (CrmSegment $s): string {
                $tone = match ($s->segment_type) {
                    'dynamic' => 'blue',
                    'static' => 'purple',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst($s->segment_type), $tone);
            })
            ->addColumn('audience_size', function (CrmSegment $s): string {
                $count = $s->members_count ?? 0;

                return '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-[#EEF4FB] text-[#0057C6]">'
                    .number_format((float) $count).' members</span>';
            })
            ->editColumn('status', function (CrmSegment $s): string {
                return $s->is_active
                    ? DataTableHtml::badge('Active', 'emerald')
                    : DataTableHtml::badge('Inactive', 'slate');
            })
            ->addColumn('owner', fn (CrmSegment $s) => e($s->owner?->name ?? 'System'))
            ->addColumn('actions', function (CrmSegment $s): string {

                $btnClass = 'inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-secondary hover:text-primary';

                $previewBtn = '<button type="button" data-action="preview"'
                    .' data-id="'.e((string) $s->id).'"'
                    .' data-name="'.e($s->name).'"'
                    .' data-entity="'.e($s->entity_type).'"'
                    .' data-type="'.e($s->segment_type).'"'
                    .' aria-label="Preview" title="Preview" class="'.$btnClass.'">'
                    .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>'
                    .'</button>';

                $deleteBtn = '<button type="button" data-action="delete"'
                    .' data-id="'.e((string) $s->id).'"'
                    .' data-name="'.e($s->name).'"'
                    .' aria-label="Archive" title="Archive" class="'.str_replace('hover:bg-secondary hover:text-primary', 'hover:bg-red-50 hover:text-red-600', $btnClass).'">'
                    .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="3" width="20" height="5" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/></svg>'
                    .'</button>';

                return '<div class="flex items-center justify-end gap-1">'.$previewBtn.$deleteBtn.'</div>';
            })
            ->orderColumn('name', 'name $1')
            ->orderColumn('entity_type', 'entity_type $1')
            ->orderColumn('segment_type', 'segment_type $1')
            ->orderColumn('status', 'is_active $1')
            ->rawColumns(['name', 'entity_type', 'segment_type', 'audience_size', 'status', 'actions'])
            ->only(['name', 'entity_type', 'segment_type', 'audience_size', 'status', 'owner', 'actions'])
            ->toJson();
    }
}
