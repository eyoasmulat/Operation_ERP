<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Access\AccessController;
use App\Models\Project;
use App\Models\ProjectDependency;
use App\Services\Projects\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProjectDependencyController extends AccessController
{
    public function __construct(private readonly ProjectService $projects) {}

    public function store(Request $request, Project $project): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'depends_on_project_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        // A person may only link to a project they can see themselves; otherwise it looks like it does not exist.
        $other = Project::query()->visibleTo($actor)->whereKey($data['depends_on_project_id'])->first();

        if ($other === null) {
            throw ValidationException::withMessages(['depends_on_project_id' => 'Please choose a project from the list.']);
        }

        try {
            $this->projects->addDependency($project, $other, $data['note'] ?? null, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Dependency added.');
    }

    public function destroy(Request $request, Project $project, ProjectDependency $dependency): RedirectResponse
    {
        try {
            $this->projects->removeDependency($project, $dependency, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Dependency removed.');
    }
}
