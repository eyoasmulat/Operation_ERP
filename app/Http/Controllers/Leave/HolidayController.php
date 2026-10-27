<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Leave\HolidayRequest;
use App\Models\Holiday;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class HolidayController extends AccessController
{
    public function index(): Response
    {
        return Inertia::render('leave/holidays/index', [
            'year' => (int) now()->year,
            'years' => Holiday::query()->orderBy('date')->get()
                ->map(fn (Holiday $holiday) => (int) $holiday->date->format('Y'))->push((int) now()->year)->unique()->sort()->values()->all(),
            'holidays' => Holiday::query()->orderBy('date')->get()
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
