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
        $sourceId = $request->integer('source_id') ?: null;
        $ownerId = $request->integer('owner_id') ?: null;
        $assignment = trim((string) $request->query('assignment', ''));

        $leads = Lead::query()->accessibleBy($request->user(), 'crm_leads.view')
            ->with(['source:id,name', 'owner:id,name', 'assignedTo:id,name'])
            ->when($status !== '' && $status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->when($sourceId !== null, fn (Builder $q) => $q->where('source_id', $sourceId))
            ->when($ownerId !== null, fn (Builder $q) => $q->where('owner_id', $ownerId))
            ->when($assignment === 'unassigned', fn (Builder $q) => $q->whereNull('assigned_to_id'))
            ->when($assignment === 'assigned', fn (Builder $q) => $q->whereNotNull('assigned_to_id'))
            ->orderByDesc('id');

        $model = new Lead;

        return DataTables::eloquent($leads)
            ->addColumn('name', fn (Lead $lead) => DataTableHtml::personLink('/crm/leads/'.$lead->id, $lead->fullName(), $lead->email ?: $lead->number))
            ->addColumn('company', fn (Lead $lead) => $lead->company_name ?: '—')
            ->addColumn('source', fn (Lead $lead) => $lead->source?->name ?? '—')
            ->addColumn('owner', fn (Lead $lead) => $lead->owner?->name ?? '—')
            ->addColumn('assignee', function (Lead $lead): string {
                if ($lead->assignedTo) {
                    return e($lead->assignedTo->name);
                }

                return '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">Unassigned</span>';
            })
            ->editColumn('status', function (Lead $lead): string {
                $value = $lead->status->value;

                return DataTableHtml::badge(StatusTones::humanize($value), match ($value) {
                    'qualified' => 'emerald',
                    'converted' => 'violet',
                    'contacted' => 'amber',
                    'unqualified' => 'red',
                    default => 'blue',
                });
            })
            ->addColumn('score', function (Lead $lead): string {
                $badge = match ($lead->score_badge) {
                    'hot' => '🔥 Hot',
                    'warm' => '🟡 Warm',
                    default => '❄️ Cold',
                };
                $color = match ($lead->score_badge) {
                    'hot' => 'red',
                    'warm' => 'amber',
                    default => 'slate',
                };
                $score = $lead->numerical_score ?? 15;

                return '<div class="flex items-center gap-1.5">'.DataTableHtml::badge($badge, $color).'<span class="text-xs text-muted-foreground font-mono">'.$score.'/100</span></div>';
            })
            ->editColumn('created_at', fn (Lead $lead) => DataTableHtml::shortDate($lead->created_at))
            ->filterColumn('name', function ($query, string $keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $query->where(function ($q) use ($like): void {
                    $q->whereRaw('LOWER(first_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(company_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(number) LIKE ?', [$like]);
                });
            })
            ->orderColumn('name', 'last_name $1')
            ->orderColumn('company', 'company_name $1')
            ->orderColumn('source', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->source(), 'name'), $dir))
            ->orderColumn('created_at', 'created_at $1')
            ->rawColumns(['name', 'status', 'score', 'assignee'])
            ->only(['name', 'company', 'source', 'owner', 'assignee', 'score', 'status', 'created_at'])
            ->toJson();
    }
}
