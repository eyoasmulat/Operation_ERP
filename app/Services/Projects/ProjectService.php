<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectDependency;
use App\Models\ProjectDocument;
use App\Models\ProjectMember;
use App\Models\ProjectMilestone;
use App\Models\ProjectOrganization;
use App\Models\ProjectStatusHistory;
use App\Models\Task;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use App\Services\StatusTransitions;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ProjectService
{
    private const DETAIL_FIELDS = [
        'name', 'description', 'business_objective', 'organizational_unit_id', 'start_date',
        'planned_end_date', 'priority', 'reporting_frequency', 'reporting_requirements',
    ];

    private const ACCESS_FIELDS = ['owner_user_id', 'lead_user_id', 'visibility'];

    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly StatusTransitions $statuses,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated project fields, optionally with member_ids
     */
    public function create(array $data, User $actor): Project
    {
        $memberIds = collect($data['member_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $participatingUnitIds = collect($data['participating_unit_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();

        $this->assertActiveUser($data['owner_user_id'] ?? null, 'owner_user_id', true);
        $this->assertActiveUser($data['lead_user_id'] ?? null, 'lead_user_id');
        $memberIds->each(fn (int $id) => $this->assertActiveUser($id, 'member_ids'));

        return DB::transaction(function () use ($data, $actor, $memberIds, $participatingUnitIds): Project {
            $initial = $this->statuses->initial('project');

            $project = Project::query()->create([
                ...Arr::only($data, [...self::DETAIL_FIELDS, ...self::ACCESS_FIELDS]),
                'project_number' => $this->ids->next('project'),
                'status' => $initial,
                'visibility' => $data['visibility'] ?? Project::VISIBILITY_UNIT,
                'created_by' => $actor->getKey(),
            ]);

            // The owner and the lead are already involved; they are not repeated as members.
            $memberIds
                ->reject(fn (int $id) => $id === (int) $project->owner_user_id || $id === (int) $project->lead_user_id)
                ->each(fn (int $id) => $project->members()->create(['user_id' => $id, 'added_by' => $actor->getKey()]));

            $participatingUnitIds
                ->reject(fn (int $id) => $id === (int) $project->organizational_unit_id)
                ->each(fn (int $id) => $project->participatingOrganizations()->create([
                    'organizational_unit_id' => $id,
                    'role' => ProjectOrganization::PARTICIPANT,
                    'added_by' => $actor->getKey(),
                ]));

            ProjectStatusHistory::query()->create([
                'project_id' => $project->id,
                'from_status' => null,
                'to_status' => $initial,
                'changed_by' => $actor->getKey(),
            ]);

            $this->audit->record('project.created', $project, null, $this->snapshot($project), null, $actor);

            return $project;
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated fields; owner, lead and visibility only when the actor may change them
     */
    public function update(Project $project, array $data, User $actor): Project
    {
        $this->assertEditable($project);

        if (array_key_exists('owner_user_id', $data)) {
            $this->assertActiveUser($data['owner_user_id'], 'owner_user_id', true);
        }

        if (! empty($data['lead_user_id'])) {
            $this->assertActiveUser($data['lead_user_id'], 'lead_user_id');
        }

        $participatingUnitIds = collect($data['participating_unit_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();

        return DB::transaction(function () use ($project, $data, $actor, $participatingUnitIds): Project {
            $before = $this->snapshot($project);

            $project->fill(Arr::only($data, [...self::DETAIL_FIELDS, ...self::ACCESS_FIELDS]));

            if (array_key_exists('lead_user_id', $data) && $data['lead_user_id'] === '') {
                $project->lead_user_id = null;
            }

            if ($project->isDirty()) {
                $project->save();

                // Tasks take their unit from the project, so access to them follows the project when it moves.
                if ($project->wasChanged('organizational_unit_id')) {
                    Task::query()->where('project_id', $project->id)->update(['organizational_unit_id' => $project->organizational_unit_id]);
                }

                if (array_key_exists('participating_unit_ids', $data)) {
                    $project->participatingOrganizations()->delete();
                    $participatingUnitIds
                        ->reject(fn (int $id) => $id === (int) $project->organizational_unit_id)
                        ->each(fn (int $id) => $project->participatingOrganizations()->create([
                            'organizational_unit_id' => $id,
                            'role' => ProjectOrganization::PARTICIPANT,
                            'added_by' => $actor->getKey(),
                        ]));
                }

                $this->audit->record('project.updated', $project, $before, $this->snapshot($project), null, $actor);
            }

            return $project;
        });
    }

    /**
     * Moves the project to another configured status. The move must be allowed by the shared status
     * rules; some statuses need a reason; completing needs the milestones to be settled.
     */
    public function changeStatus(Project $project, string $to, ?string $reason, User $actor): Project
    {
        $this->assertNotArchived($project);

        $from = (string) $project->status;
        $this->statuses->assertAllowed('project', $from, $to);

        $reason = $reason === null ? null : trim($reason);

        if (in_array($to, (array) config('projects.statuses.reason_required', []), true) && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages(['reason' => 'Please give a reason for this status change.']);
        }

        $completed = (string) config('projects.statuses.completed');

        if (in_array($to, (array) config('projects.statuses.gated_by_dependencies', []), true)) {
            $openDeps = $project->dependencies()
                ->whereHas('dependsOn', fn ($q) => $q->where('status', '!=', $completed))
                ->count();

            if ($openDeps > 0) {
                throw ValidationException::withMessages([
                    'status' => "This project cannot move on while {$openDeps} project(s) it depends on are not completed.",
                ]);
            }
        }

        if ($to === $completed && config('projects.require_closed_milestones_to_complete', true)) {
            $open = $project->milestones()->whereIn('status', [ProjectMilestone::PENDING, ProjectMilestone::IN_PROGRESS])->count();

            if ($open > 0) {
                throw ValidationException::withMessages([
                    'status' => "The project cannot be completed while {$open} milestone(s) are still open. Complete or cancel them first.",
                ]);
            }
        }

        if ($to === $completed && config('tasks.require_closed_tasks_to_complete_project', true)) {
            $openTasks = $project->tasks()->whereNotIn('status', (array) config('tasks.statuses.closed'))->count();

            if ($openTasks > 0) {
                throw ValidationException::withMessages([
                    'status' => "The project cannot be completed while {$openTasks} task(s) are still open. Complete or cancel them first.",
                ]);
            }
        }

        if ($to === $completed && config('projects.require_accepted_deliverables_to_complete', true)) {
            $openDeliverables = $project->deliverables()
                ->where('status', '!=', ProjectDeliverable::ACCEPTED)
                ->count();

            if ($openDeliverables > 0) {
                throw ValidationException::withMessages([
                    'status' => "The project cannot be completed while {$openDeliverables} deliverable(s) are not accepted. Accept or remove them first.",
                ]);
            }
        }

        return DB::transaction(function () use ($project, $from, $to, $reason, $actor, $completed): Project {
            $project->status = $to;

            if ($to === $completed) {
                $project->actual_end_date = now()->toDateString();
            } elseif ($from === $completed) {
                $project->actual_end_date = null;
            }

            $project->save();

            ProjectStatusHistory::query()->create([
                'project_id' => $project->id,
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $reason === '' ? null : $reason,
                'changed_by' => $actor->getKey(),
            ]);

            $this->audit->record('project.status_changed', $project, ['status' => $from], ['status' => $to], $reason, $actor);

            return $project;
        });
    }

    /** Archiving is the last step of the life cycle: only finished projects, and nothing is deleted. */
    public function archive(Project $project, User $actor): Project
    {
        $this->assertNotArchived($project);

        if (! $project->isClosed()) {
            throw new DomainException('Only a completed or cancelled project can be archived.');
        }

        return DB::transaction(function () use ($project, $actor): Project {
            $project->forceFill(['archived_at' => now(), 'archived_by' => $actor->getKey()])->save();
            $this->audit->record('project.archived', $project, null, null, null, $actor);

            return $project;
        });
    }

    public function restore(Project $project, User $actor): Project
    {
        if (! $project->isArchived()) {
            throw new DomainException('This project is not archived.');
        }

        return DB::transaction(function () use ($project, $actor): Project {
            $project->forceFill(['archived_at' => null, 'archived_by' => null])->save();
            $this->audit->record('project.restored', $project, null, null, null, $actor);

            return $project;
        });
    }

    public function addMember(Project $project, int $userId, ?string $roleLabel, User $actor): ProjectMember
    {
        $this->assertEditable($project);
        $this->assertActiveUser($userId, 'user_id', true);

        if ($userId === (int) $project->owner_user_id || $userId === (int) $project->lead_user_id) {
            throw ValidationException::withMessages(['user_id' => 'The owner and the lead are already part of the project.']);
        }

        if ($project->members()->where('user_id', $userId)->exists()) {
            throw ValidationException::withMessages(['user_id' => 'That person is already a member of this project.']);
        }

        return DB::transaction(function () use ($project, $userId, $roleLabel, $actor): ProjectMember {
            $member = $project->members()->create([
                'user_id' => $userId,
                'role_label' => $roleLabel === null || trim($roleLabel) === '' ? null : trim($roleLabel),
                'added_by' => $actor->getKey(),
            ]);

            $this->audit->record('project.member_added', $project, null, ['user_id' => $userId], null, $actor);

            return $member;
        });
    }

    public function removeMember(Project $project, ProjectMember $member, User $actor): void
    {
        $this->assertEditable($project);

        $userId = (int) $member->user_id;
        $openRoles = $this->openTaskRolesForUser($project, $userId);

        if ($openRoles !== []) {
            $list = implode(', ', $openRoles);

            throw new DomainException(
                "Cannot remove this member while they are still {$list} on open task(s) in this project. Reassign those tasks first."
            );
        }

        DB::transaction(function () use ($project, $member, $actor, $userId): void {
            $member->delete();

            $this->audit->record('project.member_removed', $project, ['user_id' => $userId], null, null, $actor);
        });
    }

    /**
     * @param  array{title: string, description?: ?string, due_date?: ?string, status?: ?string, sort_order?: ?int}  $data
     */
    public function saveMilestone(Project $project, ?ProjectMilestone $milestone, array $data, User $actor): ProjectMilestone
    {
        $this->assertEditable($project);

        return DB::transaction(function () use ($project, $milestone, $data, $actor): ProjectMilestone {
            $isNew = $milestone === null;
            $milestone ??= new ProjectMilestone(['project_id' => $project->id]);
            $status = $data['status'] ?? $milestone->status ?? ProjectMilestone::PENDING;

            if ($status === ProjectMilestone::COMPLETED && config('projects.milestones.block_complete_with_open_tasks', true)) {
                $this->assertMilestoneHasNoOpenTasks($project, $milestone);
            }

            $milestone->fill([
                'title' => $data['title'],
                'description' => $this->blankToNull($data['description'] ?? null),
                'due_date' => $this->blankToNull($data['due_date'] ?? null),
                'status' => $status,
                'sort_order' => $data['sort_order'] ?? $milestone->sort_order ?? ((int) $project->milestones()->max('sort_order')) + 1,
            ]);

            $milestone->completed_at = $status === ProjectMilestone::COMPLETED
                ? ($milestone->completed_at ?? now())
                : null;

            $milestone->save();

            $this->audit->record($isNew ? 'project.milestone_added' : 'project.milestone_updated', $project, null, ['milestone' => $milestone->title, 'status' => $milestone->status], null, $actor);

            return $milestone;
        });
    }

    /**
     * When every linked task on a milestone is closed, mark the milestone completed (config-driven).
     */
    public function maybeAutoCompleteMilestone(ProjectMilestone $milestone, User $actor): void
    {
        if (! config('projects.milestones.auto_complete_when_linked_tasks_closed', true)) {
            return;
        }

        if ($milestone->status === ProjectMilestone::COMPLETED || $milestone->status === ProjectMilestone::CANCELLED) {
            return;
        }

        $linked = Task::query()->where('milestone_id', $milestone->id)->count();

        if ($linked === 0) {
            return;
        }

        $open = Task::query()
            ->where('milestone_id', $milestone->id)
            ->whereNotIn('status', (array) config('tasks.statuses.closed'))
            ->count();

        if ($open > 0) {
            return;
        }

        $project = $milestone->project;

        if ($project === null || $project->isClosed() || $project->isArchived()) {
            return;
        }

        $before = $milestone->status;
        $milestone->forceFill([
            'status' => ProjectMilestone::COMPLETED,
            'completed_at' => $milestone->completed_at ?? now(),
        ])->save();

        $this->audit->record(
            'project.milestone_auto_completed',
            $project,
            ['status' => $before],
            ['milestone' => $milestone->title, 'status' => ProjectMilestone::COMPLETED],
            null,
            $actor,
        );
    }

    public function deleteMilestone(Project $project, ProjectMilestone $milestone, User $actor): void
    {
        $this->assertEditable($project);

        DB::transaction(function () use ($project, $milestone, $actor): void {
            $title = $milestone->title;
            $milestone->delete(); // its deliverables stay on the project (milestone_id becomes empty)

            $this->audit->record('project.milestone_removed', $project, ['milestone' => $title], null, null, $actor);
        });
    }

    /**
     * @param  array{title: string, description?: ?string, due_date?: ?string, status?: ?string, milestone_id?: int|string|null}  $data
     */
    public function saveDeliverable(Project $project, ?ProjectDeliverable $deliverable, array $data, User $actor): ProjectDeliverable
    {
        $this->assertEditable($project);

        $milestoneId = $this->blankToNull($data['milestone_id'] ?? null);

        if ($milestoneId !== null && ! $project->milestones()->whereKey($milestoneId)->exists()) {
            throw ValidationException::withMessages(['milestone_id' => 'That milestone does not belong to this project.']);
        }

        return DB::transaction(function () use ($project, $deliverable, $data, $milestoneId, $actor): ProjectDeliverable {
            $isNew = $deliverable === null;
            $deliverable ??= new ProjectDeliverable(['project_id' => $project->id]);
            $status = $data['status'] ?? $deliverable->status ?? ProjectDeliverable::PENDING;

            $deliverable->fill([
                'title' => $data['title'],
                'description' => $this->blankToNull($data['description'] ?? null),
                'due_date' => $this->blankToNull($data['due_date'] ?? null),
                'milestone_id' => $milestoneId,
                'status' => $status,
            ]);

            if ($status === ProjectDeliverable::ACCEPTED) {
                if ($deliverable->accepted_at === null) {
                    $deliverable->accepted_at = now();
                    $deliverable->accepted_by = $actor->getKey();
                }
            } else {
                $deliverable->accepted_at = null;
                $deliverable->accepted_by = null;
            }

            $deliverable->save();

            $this->audit->record($isNew ? 'project.deliverable_added' : 'project.deliverable_updated', $project, null, ['deliverable' => $deliverable->title, 'status' => $deliverable->status], null, $actor);

            return $deliverable;
        });
    }

    public function deleteDeliverable(Project $project, ProjectDeliverable $deliverable, User $actor): void
    {
        $this->assertEditable($project);

        DB::transaction(function () use ($project, $deliverable, $actor): void {
            $title = $deliverable->title;
            $deliverable->delete();

            $this->audit->record('project.deliverable_removed', $project, ['deliverable' => $title], null, null, $actor);
        });
    }

    /** "This project can not finish before that one does." The caller makes sure the actor may see the other project. */
    public function addDependency(Project $project, Project $dependsOn, ?string $note, User $actor): ProjectDependency
    {
        $this->assertEditable($project);

        if ($project->is($dependsOn)) {
            throw ValidationException::withMessages(['depends_on_project_id' => 'A project cannot depend on itself.']);
        }

        if ($project->dependencies()->where('depends_on_project_id', $dependsOn->id)->exists()) {
            throw ValidationException::withMessages(['depends_on_project_id' => 'This dependency already exists.']);
        }

        if ($this->dependsOnThrough($dependsOn->id, $project->id)) {
            throw ValidationException::withMessages(['depends_on_project_id' => 'That would create a circular dependency.']);
        }

        return DB::transaction(function () use ($project, $dependsOn, $note, $actor): ProjectDependency {
            $dependency = $project->dependencies()->create([
                'depends_on_project_id' => $dependsOn->id,
                'note' => $this->blankToNull($note),
                'created_by' => $actor->getKey(),
            ]);

            $this->audit->record('project.dependency_added', $project, null, ['depends_on' => $dependsOn->project_number], null, $actor);

            return $dependency;
        });
    }

    public function removeDependency(Project $project, ProjectDependency $dependency, User $actor): void
    {
        $this->assertEditable($project);

        DB::transaction(function () use ($project, $dependency, $actor): void {
            $dependency->delete();

            $this->audit->record('project.dependency_removed', $project, ['depends_on_project_id' => $dependency->depends_on_project_id], null, null, $actor);
        });
    }

    /**
     * Stores the file on the private disk (never public) and records it. Documents may be added to a
     * closed project but not to an archived one.
     */
    public function addDocument(Project $project, UploadedFile $file, string $title, User $actor): ProjectDocument
    {
        $this->assertNotArchived($project);

        $path = $file->store('project-documents', 'local');

        try {
            return DB::transaction(function () use ($project, $file, $title, $path, $actor): ProjectDocument {
                $document = $project->documents()->create([
                    'title' => $title,
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'size' => (int) $file->getSize(),
                    'uploaded_by' => $actor->getKey(),
                ]);

                $this->audit->record('project.document_added', $project, null, ['title' => $title], null, $actor);

                return $document;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }
    }

    /** Soft delete: the file stays on disk so retention is a policy decision, not a click. */
    public function removeDocument(Project $project, ProjectDocument $document, User $actor): void
    {
        $this->assertNotArchived($project);

        DB::transaction(function () use ($project, $document, $actor): void {
            $document->delete();

            $this->audit->record('project.document_removed', $project, ['title' => $document->title], null, null, $actor);
        });
    }

    /** Planning data of an archived, completed or cancelled project is read-only. */
    public function assertEditable(Project $project): void
    {
        $this->assertNotArchived($project);

        if ($project->isClosed()) {
            throw new DomainException('This project is closed, so it can no longer be edited. Reopen it by changing its status first.');
        }
    }

    public function assertNotArchived(Project $project): void
    {
        if ($project->isArchived()) {
            throw new DomainException('This project is archived. Restore it first.');
        }
    }

    /** True when $fromId already depends (directly or through other projects) on $targetId. */
    private function dependsOnThrough(int $fromId, int $targetId): bool
    {
        $seen = [$fromId => true];
        $frontier = [$fromId];

        while ($frontier !== []) {
            $next = ProjectDependency::query()->whereIn('project_id', $frontier)->pluck('depends_on_project_id')->map(fn ($id) => (int) $id)->all();

            if (in_array($targetId, $next, true)) {
                return true;
            }

            $frontier = [];

            foreach ($next as $id) {
                if (! isset($seen[$id])) {
                    $seen[$id] = true;
                    $frontier[] = $id;
                }
            }
        }

        return false;
    }

    /**
     * Roles this person still holds on open tasks of the project (assignee / reviewer / collaborator).
     *
     * @return list<string>
     */
    private function openTaskRolesForUser(Project $project, int $userId): array
    {
        $closed = (array) config('tasks.statuses.closed', []);
        $roles = [];

        $base = Task::query()
            ->where('project_id', $project->id)
            ->whereNotIn('status', $closed);

        if ((clone $base)->where('assignee_user_id', $userId)->exists()) {
            $roles[] = 'assignee';
        }

        if ((clone $base)->where('reviewer_user_id', $userId)->exists()) {
            $roles[] = 'reviewer';
        }

        if ((clone $base)->whereHas('collaborators', fn ($q) => $q->where('users.id', $userId))->exists()) {
            $roles[] = 'collaborator';
        }

        return $roles;
    }

    private function assertMilestoneHasNoOpenTasks(Project $project, ProjectMilestone $milestone): void
    {
        if (! $milestone->exists) {
            return;
        }

        $open = Task::query()
            ->where('project_id', $project->id)
            ->where('milestone_id', $milestone->id)
            ->whereNotIn('status', (array) config('tasks.statuses.closed', []))
            ->count();

        if ($open > 0) {
            throw ValidationException::withMessages([
                'status' => "This milestone cannot be completed while {$open} linked task(s) are still open. Complete or cancel them first.",
            ]);
        }
    }

    private function assertActiveUser(int|string|null $userId, string $field, bool $required = false): void
    {
        if ($userId === null || $userId === '') {
            if ($required) {
                throw ValidationException::withMessages([$field => 'Please choose a person.']);
            }

            return;
        }

        if (! User::query()->whereKey($userId)->whereNull('deactivated_at')->exists()) {
            throw ValidationException::withMessages([$field => 'That person does not exist or their account is deactivated.']);
        }
    }

    private function blankToNull(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }

    /** @return array<string, mixed> */
    private function snapshot(Project $project): array
    {
        return Arr::only($project->getAttributes(), [
            'name', 'organizational_unit_id', 'owner_user_id', 'lead_user_id', 'start_date',
            'planned_end_date', 'priority', 'status', 'visibility',
        ]);
    }
}
