<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Controller;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\EmployeeTrainingRecord;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class EmployeeHrTableController extends Controller
{
    public function training(Request $request, EmployeeProfile $employee): JsonResponse
    {
        $canManage = ! $employee->trashed() && $request->user()->can('manageTraining', $employee);

        $records = EmployeeTrainingRecord::query()->where('employee_profile_id', $employee->getKey());

        return DataTables::eloquent($records)
            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value') ?? $request->input('search');
                if ($search && is_string($search)) {
                    $like = '%'.mb_strtolower($search).'%';
                    $query->where(function ($q) use ($like): void {
                        $q->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER(provider) LIKE ?', [$like]);
                    });
                }
            }, true)
            ->editColumn('title', fn (EmployeeTrainingRecord $t) => '<span class="font-semibold text-foreground">'.e($t->title).'</span>'
                .($t->provider ? '<span class="block text-xs text-muted-foreground">'.e($t->provider).'</span>' : ''))
            ->editColumn('kind', fn (EmployeeTrainingRecord $t) => '<span class="capitalize">'.e($t->kind).'</span>')
            ->editColumn('completed_on', fn (EmployeeTrainingRecord $t) => $t->completed_on?->toDateString() ?? '—')
            ->editColumn('expires_on', fn (EmployeeTrainingRecord $t) => $t->expires_on?->toDateString() ?? '—')
            ->addColumn('actions', fn (EmployeeTrainingRecord $t) => $canManage
                ? DataTableHtml::actions([DataTableHtml::action('remove-training', 'Remove', ['id' => $t->id, 'title' => $t->title], 'danger')])
                : '')
            ->filterColumn('title', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.mb_strtolower($keyword).'%';
                $q->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER(provider) LIKE ?', [$like]);
            }))
            ->rawColumns(['title', 'kind', 'actions'])
            ->only(['title', 'kind', 'completed_on', 'expires_on', 'actions'])
            ->toJson();
    }

    public function documents(Request $request, EmployeeProfile $employee): JsonResponse
    {
        $canManage = ! $employee->trashed() && $request->user()->can('manageDocuments', $employee);

        $documents = EmployeeDocument::query()->where('employee_profile_id', $employee->getKey());

        return DataTables::eloquent($documents)
            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value') ?? $request->input('search');
                if ($search && is_string($search)) {
                    $like = '%'.mb_strtolower($search).'%';
                    $query->where(function ($q) use ($like): void {
                        $q->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER(original_name) LIKE ?', [$like]);
                    });
                }
            }, true)
            ->editColumn('title', fn (EmployeeDocument $d) => '<a class="font-semibold text-primary hover:underline" href="'
                .e(route('employees.documents.download', [$employee, $d])).'">'.e($d->title).'</a>'
                .'<span class="block text-xs text-muted-foreground">'.e($d->original_name).'</span>')
            ->editColumn('category', fn (EmployeeDocument $d) => '<span class="capitalize">'.e($d->category).'</span>')
            ->editColumn('expires_on', fn (EmployeeDocument $d) => $d->expires_on?->toDateString() ?? '—')
            ->addColumn('actions', fn (EmployeeDocument $d) => DataTableHtml::actions([
                DataTableHtml::downloadLink(
                    route('employees.documents.download', [$employee, $d]),
                    'Download document'
                ),
                ...($canManage ? [
                    DataTableHtml::iconAction(
                        'remove-document',
                        '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>',
                        'Remove document',
                        ['id' => $d->id, 'title' => $d->title],
                        'danger'
                    ),
                ] : []),
            ]))
            ->filterColumn('title', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.mb_strtolower($keyword).'%';
                $q->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER(original_name) LIKE ?', [$like]);
            }))
            ->rawColumns(['title', 'category', 'actions'])
            ->only(['title', 'category', 'expires_on', 'actions'])
            ->toJson();
    }
}
