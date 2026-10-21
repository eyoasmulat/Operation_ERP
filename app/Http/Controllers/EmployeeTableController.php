<?php

namespace App\Http\Controllers;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class EmployeeTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        $status = trim((string) $request->query('status', ''));
        $unit = $request->integer('unit') ?: null;
        $archived = $request->boolean('archived') && $actor->can('employees.delete');

        $employees = EmployeeProfile::query()
            ->accessibleBy($actor, 'employees.view')
            ->with(['organizationalUnit:id,name', 'manager:id,full_name'])
            ->when($archived, fn (Builder $q) => $q->onlyTrashed())
            ->when($status !== '', fn (Builder $q) => $q->where('employment_status', $status))
            ->when($unit !== null, fn (Builder $q) => $q->where('organizational_unit_id', $unit));

        // Relationship keys come from the model, so nothing about the schema is hard-coded here.
        $profile = new EmployeeProfile;
        $unitRelation = $profile->organizationalUnit();
        $managerRelation = $profile->manager();
        $table = $profile->getTable();

        return DataTables::eloquent($employees)
            ->editColumn('employee_number', fn (EmployeeProfile $e) => '<span class="font-mono text-xs text-slate-600">'.e($e->employee_number).'</span>')
            ->editColumn('full_name', fn (EmployeeProfile $e) => '<span class="inline-flex flex-wrap items-center gap-2 font-medium text-slate-900">'
                .e($e->full_name).($e->user_id === null ? DataTableHtml::badge('no login', 'slate') : '').'</span>')
            ->editColumn('job_title', fn (EmployeeProfile $e) => $e->job_title ?? '—')
            ->addColumn('unit', fn (EmployeeProfile $e) => $e->organizationalUnit?->name ?? '—')
            ->addColumn('manager', fn (EmployeeProfile $e) => $e->manager?->full_name ?? '—')
            ->addColumn('status', fn (EmployeeProfile $e) => $e->deleted_at !== null
                ? DataTableHtml::badge('archived', 'amber')
                : DataTableHtml::badge((string) $e->employment_status, 'green'))
            ->addColumn('actions', fn (EmployeeProfile $e) => DataTableHtml::actions([DataTableHtml::link("/employees/{$e->id}", 'View')]))
            // Name column also matches the work email, like the old search box did (case-insensitive on any database).
            ->filterColumn('full_name', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(full_name) LIKE ?', [$like])->orWhereRaw('LOWER(work_email) LIKE ?', [$like]);
            }))
            ->orderColumn('status', 'employment_status $1')
            ->orderColumn('unit', fn ($query, string $direction) => $query->orderBy(
                OrganizationalUnit::query()->select('name')->whereColumn($unitRelation->getQualifiedOwnerKeyName(), $unitRelation->getQualifiedForeignKeyName()),
                $direction,
            ))
            ->orderColumn('manager', fn ($query, string $direction) => $query->orderBy(
                DB::table("{$table} as managers")->select('managers.full_name')
                    ->whereColumn('managers.'.$managerRelation->getOwnerKeyName(), $managerRelation->getQualifiedForeignKeyName()),
                $direction,
            ))
            ->rawColumns(['employee_number', 'full_name', 'status', 'actions']) // only these are HTML; the rest is escaped by Yajra
            ->only(['employee_number', 'full_name', 'job_title', 'unit', 'manager', 'status', 'actions'])
            ->toJson();
    }
}
