<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Access\AccessController;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Services\Projects\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class ProjectMemberController extends AccessController
{
    public function __construct(private readonly ProjectService $projects) {}

    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->whereNull('deactivated_at')],
            'role_label' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $this->projects->addMember($project, (int) $data['user_id'], $data['role_label'] ?? null, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Member added.');
    }

    public function destroy(Request $request, Project $project, ProjectMember $member): RedirectResponse
    {
        try {
            $this->projects->removeMember($project, $member, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Member removed.');
    }
}
