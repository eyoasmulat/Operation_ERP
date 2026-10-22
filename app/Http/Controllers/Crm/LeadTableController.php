<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class LeadTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Lead::class);

        $status = trim((string) $request->query('status', ''));

        $leads = Lead::query()->accessibleBy($request->user(), 'crm_leads.view')
            ->with(['source:id,name'])
            ->when($status !== '' && $status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->orderByDesc('id');

        $model = new Lead;

        return DataTables::eloquent($leads)
            ->editColumn('number', fn (Lead $lead) => '<a data-inertia-link href="/crm/leads/'.e((string) $lead->id).'" class="font-medium text-brand-teal hover:text-brand-teal-hover">'
                .e($lead->number).'</a>')
            ->addColumn('name', fn (Lead $lead) => $lead->fullName())
            ->addColumn('source', fn (Lead $lead) => $lead->source?->name ?? '—')
            ->editColumn('status', function (Lead $lead): string {
                $value = $lead->status->value;

                return DataTableHtml::badge(StatusTones::humanize($value), match ($value) {
                    'qualified', 'converted' => 'green',
                    'contacted' => 'indigo',
                    'unqualified' => 'red',
                    default => 'slate',
                });
            })
            ->editColumn('created_at', fn (Lead $lead) => $lead->created_at?->toDateString() ?? '—')
            ->addColumn('actions', fn (Lead $lead) => DataTableHtml::actions([
                DataTableHtml::link("/crm/leads/{$lead->id}", 'View'),
            ]))
            ->filterColumn('name', function ($query, string $keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $query->where(function ($q) use ($like): void {
                    $q->whereRaw('LOWER(first_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(company_name) LIKE ?', [$like]);
                });
            })
            ->filterColumn('number', function ($query, string $keyword): void {
                $query->whereRaw('LOWER(number) LIKE ?', ['%'.Str::lower($keyword).'%']);
            })
            ->orderColumn('name', 'last_name $1')
            ->orderColumn('source', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->source(), 'name'), $dir))
            ->orderColumn('created_at', 'created_at $1')
            ->rawColumns(['number', 'status', 'actions'])
            ->only(['number', 'name', 'source', 'status', 'created_at', 'actions'])
            ->toJson();
    }
}
