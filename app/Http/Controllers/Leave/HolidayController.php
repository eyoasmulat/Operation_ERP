<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Leave\HolidayRequest;
use App\Models\Holiday;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Company holidays used by working-day leave calculations.
 * Guarded by leave.manage_types (same administrators who manage leave types).
 */
class HolidayController extends AccessController
{
    public function index(): Response
    {
        return Inertia::render('leave/holidays/index', [
            'holidays' => Holiday::query()->orderByDesc('date')->get()
                ->map(fn (Holiday $holiday) => [
                    'id' => $holiday->id,
                    'date' => $holiday->date->toDateString(),
                    'name' => $holiday->name,
                ])->all(),
        ]);
    }

    public function store(HolidayRequest $request): RedirectResponse
    {
        $holiday = Holiday::query()->create($request->validated());

        return redirect()->route('leave.holidays.index')->with('status', "Holiday {$holiday->name} added.");
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $name = $holiday->name;
        $holiday->delete();

        return redirect()->route('leave.holidays.index')->with('status', "Holiday {$name} removed.");
    }
}
