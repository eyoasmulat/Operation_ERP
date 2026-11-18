<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceCorrectionRequest;
use App\Services\Attendance\AttendanceService;
use App\Services\Hr\WorkCalendar;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Facades\DataTables;

/**
 * Server-side data for the Correction requests page: a table for decided requests and a card
 * per request for the ones still waiting for a decision.
 */
class AttendanceCorrectionTableController extends Controller
{
    public const STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

    private const INPUT = 'h-11 w-full rounded-lg border border-input bg-card px-3.5 text-sm text-foreground outline-none transition placeholder:text-muted-foreground focus:border-ring focus:ring-[3px] focus:ring-ring/20';

    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly WorkCalendar $calendar,
    ) {}

    /** Decided requests (approved, rejected, cancelled) as table rows. "all" means every decided request. */
    public function table(Request $request): JsonResponse
    {
        $actor = $request->user();
        $status = (string) $request->query('status', 'all');
        $month = $this->month($request);

        $requests = $this->base($request)
            ->where('status', '!=', AttendanceCorrectionRequest::PENDING)
            ->when(in_array($status, self::STATUSES, true), fn (Builder $q) => $q->where('status', $status))
            ->when(
                $month !== null,
                fn (Builder $q) => $q->whereHas(
                    'record',
                    fn (Builder $r) => $r->whereBetween('work_date', [
                        $month.'-01',
                        Carbon::parse($month.'-01')->endOfMonth()->toDateString(),
                    ]),
                ),
            )
            ->orderByDesc('attendance_correction_requests.id');

        return $this->search(DataTables::eloquent($requests), 'employee')
            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value') ?? $request->input('search');

                if ($search && is_string($search)) {
                    $like = '%'.Str::lower($search).'%';

                    $query->where(function ($w) use ($like): void {
                        $w->whereRaw('LOWER(reason) LIKE ?', [$like])
                            ->orWhereHas('record.employee', fn (Builder $e) => $e->withTrashed()->where(function ($n) use ($like): void {
                                $n->whereRaw('LOWER(full_name) LIKE ?', [$like])
                                    ->orWhereRaw('LOWER(employee_number) LIKE ?', [$like]);
                            }));
                    });
                }
            }, true)
            ->addColumn(
                'employee',
                fn (AttendanceCorrectionRequest $c) => DataTableHtml::person(
                    $c->record->employee->full_name,
                    'Record of '.$c->record->work_date->format('j M'),
                ),
            )
            ->addColumn(
                'requested',
                fn (AttendanceCorrectionRequest $c) => '<span class="block font-medium text-foreground">'.e($c->requester?->name ?? 'Removed user').'</span>'
                    .'<span class="block text-xs text-muted-foreground">'.DataTableHtml::localDateTime($c->created_at, 'text-muted-foreground').'</span>',
            )
            ->addColumn('change', fn (AttendanceCorrectionRequest $c) => $this->change($c))
            ->addColumn('status', fn (AttendanceCorrectionRequest $c) => DataTableHtml::badge(ucfirst($c->status), StatusTones::leave($c->status)))
            ->addColumn(
                'reviewed_by',
                fn (AttendanceCorrectionRequest $c) => $c->reviewer !== null
                    ? '<span class="text-foreground">'.e($c->reviewer->name).'</span>'
                    : ' <span class="text-muted-foreground">&mdash;</span>',
            )
            ->addColumn(
                'review_note',
                fn (AttendanceCorrectionRequest $c) => '<span class="text-muted-foreground">'.e(
                    $c->status === AttendanceCorrectionRequest::CANCELLED
                        ? 'Cancelled by requester'
                        : ($c->review_note ?? '-'),
                ).'</span>',
            )
            ->addColumn('actions', function (AttendanceCorrectionRequest $c) use ($actor): string {
                if (! $actor->can('update', $c->record)) {
                    return '';
                }

                $url = e('/attendance/records/'.(int) $c->attendance_record_id.'/edit');

                return '<div class="flex items-center justify-end">'
                    .'<a href="'.$url.'" data-inertia-link title="Open record" aria-label="Open record" '
                    .'class="inline-flex size-9 items-center justify-center rounded-lg text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">'
                    .'<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                    .'<path d="M12 20h9"/>'
                    .'<path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/>'
                    .'</svg>'
                    .'</a>'
                    .'</div>';
            })
            ->orderColumn('employee', fn ($query, string $dir) => $query->orderBy(
                DB::table('attendance_records')
                    ->join('employee_profiles', 'employee_profiles.id', '=', 'attendance_records.employee_profile_id')
                    ->select('employee_profiles.full_name')
                    ->whereColumn('attendance_records.id', 'attendance_correction_requests.attendance_record_id'),
                $dir,
            ))
            ->orderColumn('requested', fn ($query, string $dir) => $query->orderBy('attendance_correction_requests.created_at', $dir))
            ->orderColumn('status', fn ($query, string $dir) => $query->orderBy('attendance_correction_requests.status', $dir))
            ->rawColumns(['employee', 'requested', 'change', 'status', 'reviewed_by', 'review_note', 'actions'])
            ->only(['employee', 'requested', 'change', 'status', 'reviewed_by', 'review_note', 'actions'])
            ->toJson();
    }

    /** Pending requests as one card each, with the review note and the Approve / Reject buttons. */
    public function cards(Request $request): JsonResponse
    {
        $actor = $request->user();

        $requests = $this->base($request)
            ->where('status', AttendanceCorrectionRequest::PENDING)
            ->orderByDesc('attendance_correction_requests.id');

        return $this->search(DataTables::eloquent($requests), 'card')
            ->addColumn('card', fn (AttendanceCorrectionRequest $c) => $this->card(
                $c,
                $actor->can('review', $c),
                $actor->can('cancel', $c),
            ))
            ->addColumn('employee_id', fn (AttendanceCorrectionRequest $c) => $c->record->employee_profile_id)
            ->rawColumns(['card'])
            ->only(['card', 'employee_id'])
            ->toJson();
    }

    private function base(Request $request): Builder
    {
        return AttendanceCorrectionRequest::query()
            ->visibleTo($request->user())
            ->with([
                'record.employee:id,employee_number,full_name,user_id,deleted_at',
                'record.breaks',
                'requester:id,name',
                'reviewer:id,name',
                'adjustment',
            ]);
    }

    private function month(Request $request): ?string
    {
        $month = (string) $request->query('month', '');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : null;
    }

    /** The search box looks at the employee's name and number and at the reason. */
    private function search(EloquentDataTable $table, string $column): EloquentDataTable
    {
        return $table->filterColumn($column, fn ($query, string $keyword) => $query->where(function ($w) use ($keyword): void {
            $like = '%'.Str::lower($keyword).'%';

            $w->whereRaw('LOWER(reason) LIKE ?', [$like])
                ->orWhereHas('record.employee', fn (Builder $e) => $e->withTrashed()->where(function ($n) use ($like): void {
                    $n->whereRaw('LOWER(full_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(employee_number) LIKE ?', [$like]);
                }));
        }));
    }

    /**
     * What the person had before the change. Once a request was applied, that is the "before" kept in the history;
     * until then (or if it was never applied) it is how the record reads now.
     *
     * @return array<string, mixed>
     */
    private function before(AttendanceCorrectionRequest $c): array
    {
        return $c->status === AttendanceCorrectionRequest::APPROVED && is_array($c->adjustment?->before)
            ? $c->adjustment->before
            : $this->attendance->snapshot($c->record);
    }

    private function change(AttendanceCorrectionRequest $c): string
    {
        $before = $this->before($c);
        $proposed = (array) $c->proposed;
        $parts = [];

        if (($before['status'] ?? null) !== ($proposed['status'] ?? null)) {
            $parts[] = '<span class="text-foreground">'.e(Str::headline((string) ($before['status'] ?? '-'))).' &rarr; '.e(Str::headline((string) ($proposed['status'] ?? '-'))).'</span>';
        }

        foreach (['check_in_at' => 'In', 'check_out_at' => 'Out'] as $key => $label) {
            if ($this->moment($before[$key] ?? null) !== $this->moment($proposed[$key] ?? null)) {
                $parts[] = '<span class="whitespace-nowrap text-foreground">'.$label.' '.$this->time($before[$key] ?? null).' &rarr; '.$this->time($proposed[$key] ?? null).'</span>';
            }
        }

        if (($proposed['open_break_ended_at'] ?? null) !== null) {
            $parts[] = '<span class="whitespace-nowrap text-foreground">Break ends '.$this->time($proposed['open_break_ended_at']).'</span>';
        }

        return $parts === []
            ? '<span class="text-muted-foreground">No change</span>'
            : implode('<span class="text-muted-foreground">, </span>', $parts);
    }

    private function moment(?string $value): ?int
    {
        return $value === null ? null : Carbon::parse($value)->getTimestamp();
    }

    private function time(?string $value): string
    {
        return $value === null ? '&mdash;' : DataTableHtml::localTime($value);
    }

    private function state(string $status, ?string $in, ?string $out): string
    {
        return '<div class="mt-2">'.DataTableHtml::badge(Str::headline($status), StatusTones::attendance($status)).'</div>'
            .'<p class="mt-2 text-sm text-foreground">In '.$this->time($in).' <span class="text-muted-foreground">&middot;</span> Out '.$this->time($out).'</p>';
    }

    private function card(AttendanceCorrectionRequest $c, bool $canReview, bool $canCancel): string
    {
        $employee = $c->record->employee;
        $before = $this->before($c);
        $proposed = (array) $c->proposed;
        $id = (int) $c->getKey();

        $html = '<div data-correction-card data-id="'.$id.'" class="flex h-full flex-col gap-4 rounded-2xl border border-border bg-card p-6 text-left">'
            .'<div class="flex items-start justify-between gap-3">'
            .DataTableHtml::person($employee->full_name, $employee->employee_number.' · '.$c->record->work_date->toDateString())
            .DataTableHtml::badge('Pending', 'amber').'</div>'
            .'<p class="text-xs text-muted-foreground">Requested by '.e($c->requester?->name ?? 'someone who has since been removed').' &middot; '.DataTableHtml::localDateTime($c->created_at).'</p>'
            .'<p class="text-sm text-foreground"><span class="font-bold">Reason:</span> '.e($c->reason).'</p>'
            .'<div class="grid grid-cols-[1fr_auto_1fr] items-stretch gap-3">'
            .'<div class="rounded-xl bg-background p-3.5"><p class="text-xs font-semibold tracking-wide text-muted-foreground uppercase">Current</p>'
            .$this->state((string) ($before['status'] ?? 'absent'), $before['check_in_at'] ?? null, $before['check_out_at'] ?? null).'</div>'
            .'<span aria-hidden="true" class="grid place-items-center text-muted-foreground">&rarr;</span>'
            .'<div class="rounded-xl bg-secondary p-3.5"><p class="text-xs font-semibold tracking-wide text-primary uppercase">Proposed</p>'
            .$this->state((string) ($proposed['status'] ?? 'present'), $proposed['check_in_at'] ?? null, $proposed['check_out_at'] ?? null).'</div>'
            .'</div>';

        if (($proposed['open_break_ended_at'] ?? null) !== null) {
            $html .= '<p class="text-sm text-muted-foreground">Closes the open break at '.$this->time($proposed['open_break_ended_at']).'</p>';
        }

        if (($proposed['note'] ?? null) !== null) {
            $html .= '<p class="text-sm text-muted-foreground">Note: '.e((string) $proposed['note']).'</p>';
        }

        if ($canReview) {
            $html .= '<input type="text" data-review-note maxlength="500" aria-label="Review note for '.e($employee->full_name).'" placeholder="Review note (required to reject)" class="'.self::INPUT.'">'
                .'<div class="mt-auto grid grid-cols-2 gap-3">'
                .'<button type="button" data-action="approve" data-id="'.$id.'" class="inline-flex h-12 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90">Approve and apply</button>'
                .'<button type="button" data-action="reject" data-id="'.$id.'" class="inline-flex h-12 items-center justify-center rounded-lg border border-red-200 bg-card px-4 text-sm font-semibold text-red-700 transition-colors hover:bg-red-50">Reject</button>'
                .'</div>';
        }

        if ($canCancel) {
            $html .= '<div class="'.($canReview ? '' : 'mt-auto ').'text-right">'.DataTableHtml::action('cancel', 'Withdraw my request', ['id' => $id], 'link').'</div>';
        }

        return $html.'</div>';
    }
}
