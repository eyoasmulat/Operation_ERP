<?php

namespace App\Http\Controllers;

use App\Http\Requests\Employees\EmployeeTableFilterRequest;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Services\Employees\EmployeeTableQuery;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class EmployeeTableController extends Controller
{
    public function __construct(
        private readonly EmployeeTableQuery $tableQuery
    ) {}

    public function __invoke(EmployeeTableFilterRequest $request): JsonResponse
    {
        $actor = $request->user();

        $employees = $this->tableQuery->baseQuery($actor);

        $this->tableQuery->applyFilters(
            $employees,
            $request->filters(),
            $actor
        );

        $profile = new EmployeeProfile;
        $unitRelation = $profile->organizationalUnit();
        $managerRelation = $profile->manager();
        $table = $profile->getTable();

        return DataTables::eloquent($employees)

            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value')
                    ?? $request->input('search');

                if ($search && is_string($search)) {
                    $this->tableQuery->applySearch($query, $search);
                }
            }, true)

            ->editColumn('employee_number', fn (EmployeeProfile $e) =>
                '<span class="font-mono text-xs text-muted-foreground">'
                . e($e->employee_number)
                . '</span>'
            )

            ->editColumn('full_name', function (EmployeeProfile $e): string {
                $initials = Str::of((string) $e->full_name)
                    ->explode(' ')
                    ->filter()
                    ->take(2)
                    ->map(fn (string $part) =>
                        Str::upper(Str::substr($part, 0, 1))
                    )
                    ->implode('');

                $subline = trim(
                    ($e->work_email ?? '')
                    . ($e->user_id === null
                        ? ($e->work_email ? ' · ' : '') . 'no login'
                        : '')
                );

                return '<div class="flex items-center gap-3">'
                    . '<span class="grid size-9 shrink-0 place-items-center rounded-full bg-secondary text-xs font-bold text-primary">'
                    . e($initials)
                    . '</span>'
                    . '<span class="min-w-0">'
                    . '<span class="block truncate font-semibold text-foreground">'
                    . e($e->full_name)
                    . '</span>'
                    . ($subline !== ''
                        ? '<span class="block truncate text-xs text-muted-foreground">'
                            . e($subline)
                            . '</span>'
                        : '')
                    . '</span></div>';
            })

            ->editColumn('job_title', fn (EmployeeProfile $e) =>
                $e->job_title ?? '—'
            )

            ->addColumn('unit', fn (EmployeeProfile $e) =>
                $e->organizationalUnit?->name ?? '—'
            )

            ->addColumn('manager', fn (EmployeeProfile $e) =>
                $e->manager?->full_name ?? '—'
            )

            ->addColumn('status', function (EmployeeProfile $e): string {
                if ($e->deleted_at !== null) {
                    return DataTableHtml::badge('archived', 'slate');
                }

                $status = (string) $e->employment_status;

                $tone = match (true) {
                    str_contains(Str::lower($status), 'onboard'),
                    str_contains(Str::lower($status), 'offboard') => 'amber',

                    Str::lower($status) === 'active' => 'green',

                    default => 'slate',
                };

                return DataTableHtml::badge($status, $tone);
            })

            /*
             * Employee-specific separate action icons.
             * Shared DataTable files are not modified.
             */
            ->addColumn('actions', function (EmployeeProfile $e) use ($actor): string {
                $canEdit = $e->deleted_at === null
                    && $actor->can('update', $e);

                $canArchive = $e->deleted_at === null
                    && $actor->can('delete', $e);

                $canRestore = $e->deleted_at !== null
                    && $actor->can('restore', $e);

                $data = [
                    'id' => $e->id,
                    'name' => $e->full_name,
                    'can-edit' => $canEdit ? '1' : '0',
                    'can-archive' => $canArchive ? '1' : '0',
                    'can-restore' => $canRestore ? '1' : '0',
                ];

                $buttons = [];

                // VIEW PROFILE
                $viewIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                    . '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>'
                    . '<circle cx="12" cy="12" r="3"/>'
                    . '</svg>';

                $buttons[] = DataTableHtml::iconAction(
                    'employee-view',
                    $viewIcon,
                    'View profile',
                    $data
                );

                // EDIT EMPLOYEE
                if ($canEdit) {
                    $editIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                        . '<path d="m16 4 4 4"/>'
                        . '<path d="M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Z"/>'
                        . '</svg>';

                    $buttons[] = DataTableHtml::iconAction(
                        'employee-edit',
                        $editIcon,
                        'Edit details',
                        $data
                    );
                }

                // ARCHIVE EMPLOYEE
                if ($canArchive) {
                    $archiveIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                        . '<rect x="3" y="4" width="18" height="4" rx="1"/>'
                        . '<path d="M5 8v12h14V8"/>'
                        . '<path d="M10 12h4"/>'
                        . '</svg>';

                    $buttons[] = DataTableHtml::iconAction(
                        'employee-archive',
                        $archiveIcon,
                        'Archive employee',
                        $data,
                        'danger'
                    );
                }

                // RESTORE EMPLOYEE
                if ($canRestore) {
                    $restoreIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                        . '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/>'
                        . '<path d="M3 3v5h5"/>'
                        . '</svg>';

                    $buttons[] = DataTableHtml::iconAction(
                        'employee-restore',
                        $restoreIcon,
                        'Restore employee',
                        $data,
                        'success'
                    );
                }

                return DataTableHtml::actions($buttons);
            })

            // Search by employee name or work email.
            ->filterColumn('full_name', function ($query, string $keyword): void {
                $query->where(function ($q) use ($keyword): void {
                    $like = '%' . Str::lower($keyword) . '%';

                    $q->whereRaw('LOWER(full_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(work_email) LIKE ?', [$like]);
                });
            })

            ->orderColumn('status', 'employment_status $1')

            ->orderColumn('unit', fn ($query, string $direction) =>
                $query->orderBy(
                    OrganizationalUnit::query()
                        ->select('name')
                        ->whereColumn(
                            $unitRelation->getQualifiedOwnerKeyName(),
                            $unitRelation->getQualifiedForeignKeyName()
                        ),
                    $direction
                )
            )

            ->orderColumn('manager', fn ($query, string $direction) =>
                $query->orderBy(
                    DB::table("{$table} as managers")
                        ->select('managers.full_name')
                        ->whereColumn(
                            'managers.' . $managerRelation->getOwnerKeyName(),
                            $managerRelation->getQualifiedForeignKeyName()
                        ),
                    $direction
                )
            )

            ->rawColumns([
                'employee_number',
                'full_name',
                'status',
                'actions',
            ])

            ->only([
                'employee_number',
                'full_name',
                'job_title',
                'unit',
                'manager',
                'status',
                'actions',
            ])

            ->toJson();
    }
}
