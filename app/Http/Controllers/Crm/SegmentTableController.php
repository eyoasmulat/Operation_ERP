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
                $previewBtn = '<button type="button" data-action="preview" data-id="'.e((string) $s->id).'" data-name="'.e($s->name).'" data-entity="'.e($s->entity_type).'" data-type="'.e($s->segment_type).'" class="rounded-lg px-2.5 py-1 text-xs font-semibold text-[#0057C6] hover:bg-[#EEF4FB] transition">Preview</button>';
                $deleteBtn = '<button type="button" data-action="delete" data-id="'.e((string) $s->id).'" data-name="'.e($s->name).'" class="rounded-lg px-2 py-1 text-xs text-red-600 hover:bg-red-50 transition">Archive</button>';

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
