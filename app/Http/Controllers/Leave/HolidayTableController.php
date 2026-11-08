<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class HolidayTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $year = $request->integer('year') ?: (int) now()->year;

        $holidays = Holiday::query()->whereBetween('date', [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]);

        // Weekday number of the "date" column, written for whichever database the app runs on.
        $weekday = match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%w', date)",
            'pgsql' => 'EXTRACT(DOW FROM date)',
            default => 'DAYOFWEEK(date)',
        };

        return DataTables::eloquent($holidays)
            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value') ?? $request->input('search');
                if ($search && is_string($search)) {
                    $like = '%'.Str::lower($search).'%';
                    $query->whereRaw('LOWER(name) LIKE ?', [$like]);
                }
            }, true)
            ->editColumn('date', fn (Holiday $h) => DataTableHtml::monthDayTile($h->date))
            ->editColumn('name', fn (Holiday $h) => '<span class="font-semibold text-foreground">'.e($h->name).'</span>')
            ->addColumn('weekday', function (Holiday $h): string {
                $isWeekend = ! in_array($h->date->isoWeekday(), (array) config('hr.working_days', [1, 2, 3, 4, 5]), true);

                return '<span class="inline-flex items-center gap-2 text-muted-foreground">'.e($h->date->format('l'))
                    .($isWeekend ? '<span class="inline-flex h-6 items-center rounded-md bg-muted px-2 text-xs font-semibold text-[#33466b]">Weekend</span>' : '')
                    .'</span>';
            })
            ->addColumn('actions', fn (Holiday $h) => DataTableHtml::trashAction('remove-holiday', 'Remove holiday', [
                'id' => $h->id,
                'name' => $h->name,
                'date' => $h->date->format('j F Y'),
            ]))
            ->orderColumn('weekday', $weekday.' $1')
            ->rawColumns(['date', 'name', 'weekday', 'actions'])
            ->only(['date', 'name', 'weekday', 'actions'])
            ->toJson();
    }
}
