<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Leave\LeaveTypeRequest;
use App\Models\LeaveType;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Leave types are configuration. Every route is guarded by leave.manage_types.
 * Types are deactivated, never deleted, so existing requests keep their meaning.
 */
class LeaveTypeController extends AccessController
{
    public function index(): Response
    {
        return Inertia::render('leave/types/index', [
            'types' => LeaveType::query()->withCount('requests')->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (LeaveType $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'code' => $t->code,
                    'description' => $t->description,
                    'annual_days' => $t->annual_days,
                    'requires_approval' => $t->requires_approval,
                    'allows_half_day' => $t->allows_half_day,
                    'day_counting' => $t->day_counting,
                    'requires_document' => $t->requires_document,
                    'is_active' => $t->is_active,
                    'requests_count' => $t->requests_count,
                ])->all(),
        ]);
    }

    public function store(LeaveTypeRequest $request): RedirectResponse
    {
        $type = LeaveType::query()->create($this->attributes($request->validated()) + ['is_active' => true]);

        return redirect()->route('leave.types.index')->with('status', "Leave type {$type->name} created.");
    }

    public function update(LeaveTypeRequest $request, LeaveType $leaveType): RedirectResponse
    {
        $leaveType->update($this->attributes($request->validated()));

        return redirect()->route('leave.types.index')->with('status', "Leave type {$leaveType->name} saved.");
    }

    public function activate(LeaveType $leaveType): RedirectResponse
    {
        $leaveType->update(['is_active' => true]);

        return redirect()->route('leave.types.index')->with('status', "{$leaveType->name} is available again.");
    }

    public function deactivate(LeaveType $leaveType): RedirectResponse
    {
        $leaveType->update(['is_active' => false]);

        return redirect()->route('leave.types.index')->with('status', "{$leaveType->name} can no longer be requested. Existing requests are unchanged.");
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'code' => $data['code'],
            'description' => $data['description'] ?? null,
            'annual_days' => ($data['annual_days'] ?? null) === null || $data['annual_days'] === '' ? null : (float) $data['annual_days'],
            'requires_approval' => (bool) $data['requires_approval'],
            'allows_half_day' => (bool) $data['allows_half_day'],
            'day_counting' => $data['day_counting'],
            'requires_document' => (bool) $data['requires_document'],
        ];
    }
}
