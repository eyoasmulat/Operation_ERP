<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Projects\ProjectScopeChangeRequest;
use App\Models\Project;
use App\Models\ProjectScopeChange;
use App\Services\Projects\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class ProjectScopeChangeController extends AccessController
{
    public function __construct(private readonly ProjectService $projects) {}

    public function store(ProjectScopeChangeRequest $request, Project $project): RedirectResponse
    {
        Gate::authorize('manageScope', $project);

        try {
            $this->projects->requestScopeChange($project, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Scope change requested. It needs approval before it applies.');
    }

    public function decide(Request $request, Project $project, ProjectScopeChange $scopeChange): RedirectResponse
    {
        // Requesting and approving are separate permissions: raising a change never lets you approve it.
        Gate::authorize('approveScope', $project);
        abort_unless((int) $scopeChange->project_id === (int) $project->id, 404);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'decision_note' => ['nullable', 'string', 'max:3000'],
        ]);

        try {
            $this->projects->decideScopeChange($project, $scopeChange, $data['decision'] === 'approved', $data['decision_note'] ?? null, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', $data['decision'] === 'approved' ? 'Scope change approved.' : 'Scope change rejected.');
    }

    public function withdraw(Request $request, Project $project, ProjectScopeChange $scopeChange): RedirectResponse
    {
        Gate::authorize('manageScope', $project);
        abort_unless((int) $scopeChange->project_id === (int) $project->id, 404);

        // Only the person who raised it takes it back; approvers reject instead.
        abort_unless((int) $scopeChange->requested_by === (int) $request->user()->getKey(), 403);

        try {
            $this->projects->withdrawScopeChange($project, $scopeChange, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Scope change withdrawn.');
    }
}
