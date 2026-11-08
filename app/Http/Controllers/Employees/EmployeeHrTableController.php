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

/** Server-side (Yajra) rows for the Training and Documents tabs of the employee profile. */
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
            // A plain link (no data-inertia-link) so the browser downloads the file instead of an Inertia visit.
            ->editColumn('title', fn (EmployeeDocument $d) => '<a class="font-semibold text-primary hover:underline" href="'
                .e(route('employees.documents.download', [$employee, $d])).'">'.e($d->title).'</a>'
                .'<span class="block text-xs text-muted-foreground">'.e($d->original_name).'</span>')
            ->editColumn('category', fn (EmployeeDocument $d) => '<span class="capitalize">'.e($d->category).'</span>')
            ->editColumn('expires_on', fn (EmployeeDocument $d) => $d->expires_on?->toDateString() ?? '—')
            ->addColumn('actions', fn (EmployeeDocument $d) => $canManage
                ? DataTableHtml::actions([DataTableHtml::action('remove-document', 'Remove', ['id' => $d->id, 'title' => $d->title], 'danger')])
                : '')
            ->filterColumn('title', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.mb_strtolower($keyword).'%';
                $q->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER(original_name) LIKE ?', [$like]);
            }))
            ->rawColumns(['title', 'category', 'actions'])
            ->only(['title', 'category', 'expires_on', 'actions'])
            ->toJson();
    }
}
