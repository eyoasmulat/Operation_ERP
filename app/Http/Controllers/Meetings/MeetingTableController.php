<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\Task;
use App\Services\StatusTransitions;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class MeetingTableController extends Controller
{
    public function __construct(private readonly StatusTransitions $statuses) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        $status = trim((string) $request->query('status', ''));
        $projectId = $request->integer('project') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $taskId = $request->integer('task') ?: null;
        $mine = $request->boolean('mine');
        $labels = $this->statuses->labels('meeting');

        if ($taskId !== null && $projectId === null) {
            $task = Task::query()->find($taskId);
            if ($task?->project_id !== null) {
                $projectId = (int) $task->project_id;
            }
        }

        $meetings = Meeting::query()
            ->visibleTo($actor)
            ->with(['organizationalUnit:id,name', 'project:id,project_number,name', 'organizer:id,name'])
            ->withCount(['participants', 'actionItems'])
            ->when($status !== '', fn (Builder $q) => $q->where('meetings.status', $status))
            ->when($projectId !== null, fn (Builder $q) => $q->where('meetings.project_id', $projectId))
            ->when($unitId !== null, fn (Builder $q) => $q->where('meetings.organizational_unit_id', $unitId))
            ->when($taskId !== null, fn (Builder $q) => $q->whereHas('actionItems', fn (Builder $a) => $a->where('task_id', $taskId)))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('meetings.organizer_user_id', $actor->id)
                ->orWhereHas('participants', fn (Builder $p) => $p->where('user_id', $actor->id))))
            ->orderByDesc('meetings.starts_at')
            ->orderByDesc('meetings.id');

        return DataTables::eloquent($meetings)
            ->editColumn('meeting_number', fn (Meeting $m) => '<span class="inline-flex flex-col gap-0.5">'
                .'<a data-inertia-link href="/meetings/'.e((string) $m->id).'" class="font-mono text-xs text-slate-600 hover:underline">'.e($m->meeting_number).'</a>'
                .'<span class="font-medium text-slate-900">'.e($m->title).'</span></span>')
            ->editColumn('starts_at', fn (Meeting $m) => $m->starts_at?->toDateTimeString() ?? '—')
            ->addColumn('scope', function (Meeting $m): string {
                $parts = array_filter([
                    $m->organizationalUnit?->name,
                    $m->project === null ? null : "{$m->project->project_number} · {$m->project->name}",
                ]);

                return $parts === [] ? '—' : e(implode(' · ', $parts));
            })
            ->addColumn('organizer', fn (Meeting $m) => e($m->organizer?->name ?? '—'))
            ->addColumn('status', fn (Meeting $m) => DataTableHtml::badge($labels[$m->status] ?? $m->status, StatusTones::meeting((string) $m->status)))
            ->addColumn('people', fn (Meeting $m) => e("{$m->participants_count} people · {$m->action_items_count} actions"))
            ->addColumn('actions', fn (Meeting $m) => DataTableHtml::actions([DataTableHtml::link("/meetings/{$m->id}", 'View')]))
            ->filterColumn('meeting_number', function (Builder $query, string $keyword): void {
                $keyword = '%'.mb_strtolower($keyword).'%';
                $query->where(fn (Builder $w) => $w
                    ->whereRaw('LOWER(meetings.meeting_number) LIKE ?', [$keyword])
                    ->orWhereRaw('LOWER(meetings.title) LIKE ?', [$keyword]));
            })
            ->rawColumns(['meeting_number', 'status', 'actions'])
            ->only(['meeting_number', 'starts_at', 'scope', 'organizer', 'status', 'people', 'actions'])
            ->toJson();
    }
}
