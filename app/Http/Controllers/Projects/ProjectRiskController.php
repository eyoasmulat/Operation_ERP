<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Projects\ProjectRiskRequest;
use App\Models\Project;
use App\Models\ProjectRisk;
use App\Services\Projects\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class ProjectRiskController extends AccessController
{
    public function __construct(private readonly ProjectService $projects) {}

    public function store(ProjectRiskRequest $request, Project $project): RedirectResponse
    {
        Gate::authorize('manageRisks', $project);

        try {
            $this->projects->saveRisk($project, null, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Risk logged.');
    }

    public function update(ProjectRiskRequest $request, Project $project, ProjectRisk $risk): RedirectResponse
    {
        Gate::authorize('manageRisks', $project);
        abort_unless((int) $risk->project_id === (int) $project->id, 404);

        try {
            $this->projects->saveRisk($project, $risk, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Risk updated.');
    }

    public function destroy(Request $request, Project $project, ProjectRisk $risk): RedirectResponse
    {
        Gate::authorize('manageRisks', $project);
        abort_unless((int) $risk->project_id === (int) $project->id, 404);

        try {
            $this->projects->archiveRisk($project, $risk, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Risk archived. Its history is kept.');
    }
}
