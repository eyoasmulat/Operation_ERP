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
use Illuminate\Support\Carbon;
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

        // Calendar mode: the meetings calendar asks this same endpoint for one month plus the days of the
        // neighbouring weeks that its grid shows. In list mode there is no month and nothing changes.
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? (string) $request->query('month') : '';
        $from = $to = '';

        if ($month !== '') {
            $first = Carbon::parse("{$month}-01");
            $from = $first->copy()->startOfWeek(Carbon::SUNDAY)->toDateString();
            $to = $first->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY)->toDateString();
        }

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
            ->when($month !== '', fn (Builder $q) => $q
                ->where('meetings.starts_at', '>=', $from.' 00:00:00')
                ->where('meetings.starts_at', '<=', $to.' 23:59:59'))
            ->orderByDesc('meetings.starts_at')
            ->orderByDesc('meetings.id');

        return DataTables::eloquent($meetings)
            ->editColumn('meeting_number', fn (Meeting $m) => '<div class="min-w-0"><a data-inertia-link href="/meetings/'.e((string) $m->id).'" class="font-semibold text-foreground hover:text-primary">'
                .e($m->title).'</a><div class="font-mono text-xs text-muted-foreground">'.e($m->meeting_number).'</div></div>')
            ->editColumn('starts_at', fn (Meeting $m) => $m->starts_at === null
                ? '<span class="text-muted-foreground">—</span>'
                : '<div class="flex items-center gap-3">'.DataTableHtml::dateTile($m->starts_at)
                    .'<span class="text-sm text-muted-foreground">'.e($m->starts_at->format('H:i').($m->ends_at === null ? '' : ' to '.$m->ends_at->format('H:i'))).'</span></div>')
            ->addColumn('scope', function (Meeting $m): string {
                $parts = array_filter([
                    $m->organizationalUnit?->name,
                    $m->project === null ? null : "{$m->project->project_number} · {$m->project->name}",
                ]);

                return '<span class="text-muted-foreground">'.($parts === [] ? '—' : e(implode(' · ', $parts))).'</span>';
            })
            ->addColumn('organizer', fn (Meeting $m) => $m->organizer === null ? '<span class="text-muted-foreground">—</span>' : DataTableHtml::person($m->organizer->name))
            ->addColumn('status', fn (Meeting $m) => DataTableHtml::badge($labels[$m->status] ?? $m->status, StatusTones::meeting((string) $m->status)))
            ->addColumn('people', fn (Meeting $m) => '<span class="text-muted-foreground">'.e("{$m->participants_count} people · {$m->action_items_count} actions").'</span>')
            ->addColumn('actions', fn (Meeting $m) => DataTableHtml::actions([DataTableHtml::linkButton("/meetings/{$m->id}", 'Open')]))
            // Raw (unescaped) JSON for the calendar view; React renders these as text, never as HTML.
            ->addColumn('cal', fn (Meeting $m) => [
                'id' => $m->id,
                'title' => $m->title,
                'date' => $m->starts_at?->format('Y-m-d'),
                'start' => $m->starts_at?->format('H:i'),
                'end' => $m->ends_at?->format('H:i'),
                'status' => $m->status,
            ])
            ->filterColumn('meeting_number', function (Builder $query, string $keyword): void {
                $keyword = '%'.mb_strtolower($keyword).'%';
                $query->where(fn (Builder $w) => $w
                    ->whereRaw('LOWER(meetings.meeting_number) LIKE ?', [$keyword])
                    ->orWhereRaw('LOWER(meetings.title) LIKE ?', [$keyword]));
            })
            ->rawColumns(['meeting_number', 'starts_at', 'scope', 'organizer', 'status', 'people', 'actions', 'cal'])
            ->only(['meeting_number', 'starts_at', 'scope', 'organizer', 'status', 'people', 'actions', 'cal'])
            ->toJson();
    }
}
