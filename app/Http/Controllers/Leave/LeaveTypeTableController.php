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

        $counting = in_array(
            $request->query('counting'),
            ['working_days', 'calendar_days'],
            true
        ) ? (string) $request->query('counting') : '';

        $types = LeaveType::query()
            ->withCount('requests')
            ->when(
                $status === 'active',
                fn (Builder $q) => $q->where('is_active', true)
            )
            ->when(
                $status === 'inactive',
                fn (Builder $q) => $q->where('is_active', false)
            )
            ->when(
                $counting !== '',
                fn (Builder $q) => $q->where('day_counting', $counting)
            );

        return DataTables::eloquent($types)
            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value')
                    ?? $request->input('search');

                if ($search && is_string($search)) {
                    $like = '%'.Str::lower($search).'%';

                    $query->where(function ($q) use ($like): void {
                        $q->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                            ->orWhereRaw(
                                "LOWER(COALESCE(description, '')) LIKE ?",
                                [$like]
                            );
                    });
                }
            }, true)

            ->addColumn('type', function (LeaveType $t): string {
                $tile = Str::upper(Str::substr((string) $t->code, 0, 2));

                return '<div class="flex items-center gap-3">'
                    .'<span class="grid size-10 shrink-0 place-items-center rounded-xl text-xs font-bold text-white '
                    .($t->is_active ? 'bg-primary' : 'bg-primary/40')
                    .'">'.e($tile).'</span>'
                    .'<span class="min-w-0">'
                    .'<span class="block truncate font-semibold text-foreground">'
                    .e($t->name)
                    .'</span>'
                    .($t->description
                        ? '<span class="block truncate text-xs text-muted-foreground">'
                            .e($t->description)
                            .'</span>'
                        : '')
                    .'</span></div>';
            })

            ->editColumn('annual_days', function (LeaveType $t): string {
                if ($t->annual_days === null) {
                    return '<span class="font-bold text-foreground">No limit</span>';
                }

                $value = (float) $t->annual_days;

                $formatted = floor($value) === $value
                    ? (string) (int) $value
                    : number_format($value, 1);

                return '<span class="font-bold text-foreground">'
                    .e($formatted)
                    .'</span>';
            })

            ->addColumn(
                'payment',
                fn (LeaveType $t): string => DataTableHtml::badge(
                    $t->is_paid ? 'Paid' : 'Unpaid',
                    $t->is_paid ? 'green' : 'orange'
                )
            )

            ->addColumn(
                'counting',
                fn (LeaveType $t) => $t->day_counting === 'calendar_days'
                    ? 'Calendar days'
                    : 'Working days'
            )

            ->addColumn('rules', function (LeaveType $t): string {
                $chips = array_filter([
                    $t->requires_approval ? 'Approval' : null,
                    $t->allows_half_day ? 'Half day' : null,
                    $t->requires_document ? 'Document' : null,
                ]);

                if ($chips === []) {
                    return '<span class="text-muted-foreground">—</span>';
                }

                return '<div class="flex flex-wrap gap-1.5">'
                    .implode('', array_map(
                        fn (string $chip) => '<span class="'.self::CHIP.'">'
                            .e($chip)
                            .'</span>',
                        $chips
                    ))
                    .'</div>';
            })

            ->editColumn(
                'requests_count',
                fn (LeaveType $t) => (string) $t->requests_count
            )

            ->addColumn(
                'status',
                fn (LeaveType $t) => DataTableHtml::badge(
                    $t->is_active ? 'Active' : 'Inactive',
                    $t->is_active ? 'green' : 'slate'
                )
            )

            ->addColumn('actions', function (LeaveType $t): string {
                $data = [
                    'id' => $t->id,
                    'name' => $t->name,
                    'code' => $t->code,
                    'description' => $t->description ?? '',
                    'annual-days' => $t->annual_days === null
                        ? ''
                        : (string) (float) $t->annual_days,
                    'day-counting' => $t->day_counting,
                    'is-paid' => $t->is_paid ? '1' : '0',
                    'approval' => $t->requires_approval ? '1' : '0',
                    'half-day' => $t->allows_half_day ? '1' : '0',
                    'document' => $t->requires_document ? '1' : '0',
                    'active' => $t->is_active ? '1' : '0',
                ];

                $buttons = [];

                $buttons[] = DataTableHtml::iconAction(
                    'leave-type-edit',
                    '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 4 4 4"/><path d="M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Z"/></svg>',
                    'Edit leave type',
                    $data
                );

                $buttons[] = DataTableHtml::iconAction(
                    'leave-type-view-requests',
                    '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>',
                    'View requests',
                    $data
                );

                if ($t->is_active) {
                    $buttons[] = DataTableHtml::iconAction(
                        'leave-type-deactivate',
                        '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.36 6.64A9 9 0 0 1 20.77 15"/><path d="M6.16 6.16a9 9 0 1 0 12.68 12.68"/><path d="M12 2v4"/><path d="m2 2 20 20"/></svg>',
                        'Deactivate leave type',
                        $data,
                        'danger'
                    );
                } else {
                    $buttons[] = DataTableHtml::iconAction(
                        'leave-type-activate',
                        '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.36 6.64A9 9 0 0 1 20.77 15"/><path d="M6.16 6.16a9 9 0 1 0 12.68 12.68"/><path d="M12 2v4"/><path d="m2 2 20 20"/></svg>',
                        'Activate leave type',
                        $data
                    );
                }

                return DataTableHtml::actions($buttons);
            })

            ->filterColumn('type', function ($query, string $keyword): void {
                $like = '%'.Str::lower($keyword).'%';

                $query->where(function ($q) use ($like): void {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                        ->orWhereRaw(
                            "LOWER(COALESCE(description, '')) LIKE ?",
                            [$like]
                        );
                });
            })

            ->orderColumn('type', 'name $1')
            ->orderColumn('counting', 'day_counting $1')
            ->orderColumn('status', 'is_active $1')

            ->rawColumns([
                'type',
                'annual_days',
                'payment',
                'rules',
                'status',
                'actions',
            ])

            ->only([
                'type',
                'annual_days',
                'payment',
                'counting',
                'rules',
                'requests_count',
                'status',
                'actions',
            ])

            ->toJson();
    }
}
