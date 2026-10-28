<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\MeetingNote;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class MeetingNoteTableController extends Controller
{
    public function __invoke(Request $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('view', $meeting);
        Gate::authorize('viewAny', MeetingNote::class);

        $actor = $request->user();

        $notes = MeetingNote::query()
            ->where('meeting_notes.meeting_id', $meeting->id)
            ->visibleTo($actor)
            ->with(['author:id,name', 'meeting:id,status,organizational_unit_id,project_id'])
            ->orderByDesc('meeting_notes.created_at')
            ->orderByDesc('meeting_notes.id');

        return DataTables::eloquent($notes)
            ->addColumn('note', fn (MeetingNote $n) => '<div class="min-w-0">'
                .($n->title === null || $n->title === '' ? '' : '<div class="font-semibold text-foreground">'.e($n->title).'</div>')
                .'<div class="whitespace-pre-wrap text-sm text-muted-foreground">'.e(Str::limit($n->body, 1500)).'</div></div>')
            ->addColumn('author', fn (MeetingNote $n) => $n->author === null
                ? '<span class="text-muted-foreground">—</span>'
                : DataTableHtml::person($n->author->name))
            ->addColumn('written', fn (MeetingNote $n) => '<time data-local-datetime datetime="'.e($n->created_at->toIso8601String()).'" class="text-sm text-muted-foreground">'
                .e($n->created_at->format('d M Y, H:i')).'</time>')
            ->addColumn('actions', function (MeetingNote $n) use ($actor): string {
                $buttons = [];

                if ($actor->can('update', $n)) {
                    $buttons[] = DataTableHtml::action('edit-note', 'Edit', [
                        'id' => $n->id,
                        'title' => (string) $n->title,
                        'body' => $n->body,
                    ]);
                }

                if ($actor->can('delete', $n)) {
                    $buttons[] = DataTableHtml::trashAction('delete-note', 'Delete note', ['id' => $n->id]);
                }

                return DataTableHtml::actions($buttons);
            })
            ->filterColumn('note', function (Builder $query, string $keyword): void {
                $keyword = '%'.mb_strtolower($keyword).'%';
                $query->where(fn (Builder $w) => $w
                    ->whereRaw('LOWER(meeting_notes.title) LIKE ?', [$keyword])
                    ->orWhereRaw('LOWER(meeting_notes.body) LIKE ?', [$keyword]));
            })
            ->orderColumn('written', 'meeting_notes.created_at $1')
            ->rawColumns(['note', 'author', 'written', 'actions'])
            ->only(['note', 'author', 'written', 'actions'])
            ->toJson();
    }
}
