<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Access\AccessController;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Services\Projects\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class ProjectMilestoneController extends AccessController
{
    public function __construct(private readonly ProjectService $projects) {}

    public function store(Request $request, Project $project): RedirectResponse
    {
        try {
            $this->projects->saveMilestone($project, null, $this->validated($request), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Milestone added.');
    }

    public function update(Request $request, Project $project, ProjectMilestone $milestone): RedirectResponse
    {
        try {
            $this->projects->saveMilestone($project, $milestone, $this->validated($request), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Milestone saved.');
    }

    public function destroy(Request $request, Project $project, ProjectMilestone $milestone): RedirectResponse
    {
        try {
            $this->projects->deleteMilestone($project, $milestone, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Milestone removed.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date'],
            // Weight in the project's progress (1–100); 1 = counts like any other item.
            'progress_weight' => ['nullable', 'integer', 'min:1', 'max:100'],
            'status' => ['nullable', Rule::in(ProjectMilestone::STATUSES)],
        ]);
    }
}
