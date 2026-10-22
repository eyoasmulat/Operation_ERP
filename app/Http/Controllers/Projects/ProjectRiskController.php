<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Access\AccessController;
use App\Models\Project;
use App\Models\ProjectRisk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProjectRiskController extends AccessController
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('manageRisks', $project);

        $data = $this->validated($request);
        $risk = $project->risks()->create([...$data, 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);

        return back()->with('status', "Risk {$risk->title} created.");
    }

    public function update(Request $request, Project $project, ProjectRisk $risk): RedirectResponse
    {
        Gate::authorize('manageRisks', $project);
        abort_unless((int) $risk->project_id === (int) $project->id, 404);

        $risk->fill([...$this->validated($request), 'updated_by' => $request->user()->id])->save();

        return back()->with('status', 'Project risk updated.');
    }

    public function destroy(Request $request, Project $project, ProjectRisk $risk): RedirectResponse
    {
        Gate::authorize('manageRisks', $project);
        abort_unless((int) $risk->project_id === (int) $project->id, 404);

        $risk->delete();

        return back()->with('status', 'Project risk archived.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['nullable', 'string', 'max:50'],
            'probability' => ['required', 'integer', 'min:1', 'max:5'],
            'impact' => ['required', 'integer', 'min:1', 'max:5'],
            'status' => ['required', Rule::in(ProjectRisk::STATUSES)],
            'owner_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deactivated_at')],
            'mitigation_plan' => ['nullable', 'string', 'max:5000'],
            'contingency_plan' => ['nullable', 'string', 'max:5000'],
            'target_resolution_date' => ['nullable', 'date'],
        ]);
    }
}
