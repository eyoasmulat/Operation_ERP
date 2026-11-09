<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class LeaveTypeTableController extends Controller
{
    private const CHIP = 'inline-flex h-6 items-center rounded-md bg-muted px-2 text-xs font-semibold text-[#33466b]';

    public function __invoke(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', '');
        $counting = in_array($request->query('counting'), ['working_days', 'calendar_days'], true) ? (string) $request->query('counting') : '';

        $types = LeaveType::query()
            ->withCount('requests')
            ->when($status === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->when($counting !== '', fn (Builder $q) => $q->where('day_counting', $counting));

        return DataTables::eloquent($types)
            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value') ?? $request->input('search');
                if ($search && is_string($search)) {
                    $like = '%'.Str::lower($search).'%';
                    $query->where(function ($q) use ($like): void {
                        $q->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(description, \'\')) LIKE ?', [$like]);
                    });
                }
            }, true)
            ->addColumn('type', function (LeaveType $t): string {
                $tile = Str::upper(Str::substr((string) $t->code, 0, 2));

                return '<div class="flex items-center gap-3">'
                    .'<span class="grid size-10 shrink-0 place-items-center rounded-xl text-xs font-bold text-white '.($t->is_active ? 'bg-primary' : 'bg-primary/40').'">'.e($tile).'</span>'
                    .'<span class="min-w-0"><span class="block truncate font-semibold text-foreground">'.e($t->name).'</span>'
                    .($t->description ? '<span class="block truncate text-xs text-muted-foreground">'.e($t->description).'</span>' : '')
                    .'</span></div>';
            })
            ->editColumn('annual_days', function (LeaveType $t): string {
                if ($t->annual_days === null) {
                    return '<span class="font-bold text-foreground">No limit</span>';
                }

                $value = (float) $t->annual_days;

                return '<span class="font-bold text-foreground">'.e(floor($value) === $value ? (string) (int) $value : number_format($value, 1)).'</span>';
            })
            ->addColumn('counting', fn (LeaveType $t) => $t->day_counting === 'calendar_days' ? 'Calendar days' : 'Working days')
            ->addColumn('rules', function (LeaveType $t): string {
                $chips = array_filter([
                    $t->requires_approval ? 'Approval' : null,
                    $t->allows_half_day ? 'Half day' : null,
                    $t->requires_document ? 'Document' : null,
                ]);

                if ($chips === []) {
                    return '<span class="text-muted-foreground">—</span>';
                }

                return '<div class="flex flex-wrap gap-1.5">'.implode('', array_map(fn (string $chip) => '<span class="'.self::CHIP.'">'.e($chip).'</span>', $chips)).'</div>';
            })
            ->editColumn('requests_count', fn (LeaveType $t) => (string) $t->requests_count)
            ->addColumn('status', fn (LeaveType $t) => DataTableHtml::badge($t->is_active ? 'Active' : 'Inactive', $t->is_active ? 'green' : 'slate'))
            ->addColumn('actions', fn (LeaveType $t) => DataTableHtml::rowMenu([
                'id' => $t->id,
                'name' => $t->name,
                'code' => $t->code,
                'description' => $t->description ?? '',
                'annual-days' => $t->annual_days === null ? '' : (string) (float) $t->annual_days,
                'day-counting' => $t->day_counting,
                'approval' => $t->requires_approval ? '1' : '0',
                'half-day' => $t->allows_half_day ? '1' : '0',
                'document' => $t->requires_document ? '1' : '0',
                'active' => $t->is_active ? '1' : '0',
            ]))
            ->filterColumn('type', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(description, \'\')) LIKE ?', [$like]);
            }))
            ->orderColumn('type', 'name $1')
            ->orderColumn('counting', 'day_counting $1')
            ->orderColumn('status', 'is_active $1')
            ->rawColumns(['type', 'annual_days', 'rules', 'status', 'actions'])
            ->only(['type', 'annual_days', 'counting', 'rules', 'requests_count', 'status', 'actions'])
            ->toJson();
    }
}
