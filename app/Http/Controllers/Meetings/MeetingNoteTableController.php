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
            ->addColumn('note', function (MeetingNote $n) use ($actor): string {
                $canEdit = $actor->can('update', $n) ? '1' : '0';
                $title = (string) ($n->title ?? '');
                $preview = $title !== '' ? $title : Str::limit($n->body, 80);
                $snippet = $title !== '' ? Str::limit($n->body, 160) : Str::limit($n->body, 220);

                return '<button type="button" data-action="open-note"'
                    .' data-id="'.e((string) $n->id).'"'
                    .' data-title="'.e($title).'"'
                    .' data-body="'.e($n->body).'"'
                    .' data-author="'.e($n->author?->name ?? '').'"'
                    .' data-written="'.e($n->created_at->format('d M Y, H:i')).'"'
                    .' data-can-edit="'.$canEdit.'"'
                    .' class="w-full min-w-0 rounded-xl border border-amber-200/80 bg-[#fff7d6] px-3.5 py-3 text-left shadow-[0_1px_0_rgba(180,140,40,0.25)] transition hover:-translate-y-0.5 hover:shadow-md focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none">'
                    .'<div class="font-semibold text-amber-950">'.e($preview).'</div>'
                    .($snippet !== '' && $snippet !== $preview
                        ? '<div class="mt-1 line-clamp-3 whitespace-pre-wrap text-sm text-amber-900/75">'.e($snippet).'</div>'
                        : '')
                    .'<div class="mt-2 text-[11px] font-medium tracking-wide text-amber-800/70 uppercase">Open sticky note</div>'
                    .'</button>';
            })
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
                        'author' => (string) ($n->author?->name ?? ''),
                        'written' => $n->created_at->format('d M Y, H:i'),
                        'can-edit' => '1',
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
