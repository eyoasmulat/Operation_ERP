<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Access\AccessController;
use App\Models\Project;
use App\Models\ProjectScopeChange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProjectScopeChangeController extends AccessController
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('manageScope', $project);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'business_justification' => ['nullable', 'string', 'max:5000'],
        ]);

        $project->scopeChanges()->create([...$data, 'requested_by' => $request->user()->id]);

        return back()->with('status', 'Scope change requested.');
    }

    public function decide(Request $request, Project $project, ProjectScopeChange $scopeChange): RedirectResponse
    {
        Gate::authorize('manageScope', $project);
        abort_unless((int) $scopeChange->project_id === (int) $project->id, 404);

        $data = $request->validate([
            'decision' => ['required', Rule::in([ProjectScopeChange::APPROVED, ProjectScopeChange::REJECTED])],
            'decision_note' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($scopeChange, $data, $request): void {
            $scopeChange->forceFill([
                'status' => $data['decision'],
                'decided_by' => $request->user()->id,
                'decision_note' => $data['decision_note'] ?? null,
                'decided_at' => now(),
            ])->save();
        });

        return back()->with('status', 'Scope change decision recorded.');
    }
}
