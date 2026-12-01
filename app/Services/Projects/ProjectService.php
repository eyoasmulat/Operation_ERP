<?php

namespace App\Services\Projects;

use App\Authorization\AccessResolver;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectDependency;
use App\Models\ProjectDocument;
use App\Models\ProjectMember;
use App\Models\ProjectMilestone;
use App\Models\ProjectOrganization;
use App\Models\ProjectRisk;
use App\Models\ProjectRiskHistory;
use App\Models\ProjectScopeChange;
use App\Models\ProjectStatusHistory;
use App\Models\Status;
use App\Models\Task;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use App\Services\Notifications\OperationalNotifier;
use App\Services\StatusTransitions;
use App\Services\Workflow\WorkflowEngine;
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

    private const RISK_FIELDS = [
        'title', 'description', 'category', 'probability', 'impact', 'owner_user_id',
        'mitigation_plan', 'contingency_plan', 'target_resolution_date',
    ];

    private const ACCESS_FIELDS = ['owner_user_id', 'lead_user_id', 'visibility'];

    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly StatusTransitions $statuses,
        private readonly AuditTrail $audit,
        private readonly ProjectAccess $access,
        private readonly AccessResolver $resolver,
        private readonly OperationalNotifier $notifier,
        private readonly WorkflowEngine $workflow,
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

        // Without the widest reach people can only be added from the owning and participating organizations.
        $outsiders = $memberIds
            ->reject(fn (int $id) => $id === (int) ($data['owner_user_id'] ?? 0) || $id === (int) ($data['lead_user_id'] ?? 0));

        if ($outsiders->isNotEmpty() && ! $this->resolver->reach($actor, 'projects.manage_members')->unrestricted) {
            $eligible = $this->access->userIdsInUnits(
                collect([(int) ($data['organizational_unit_id'] ?? 0), ...$participatingUnitIds->all()])->filter()->unique()->values()->all(),
            );

            if ($outsiders->contains(fn (int $id) => ! in_array($id, $eligible, true))) {
                throw ValidationException::withMessages(['member_ids' => 'Members must belong to the owning organization or a participating organization.']);
            }
        }

        return DB::transaction(function () use ($data, $actor, $memberIds, $participatingUnitIds): Project {
            $initial = $this->statuses->initial('project');

            $project = Project::query()->create([
                ...Arr::only($data, [...self::DETAIL_FIELDS, ...self::ACCESS_FIELDS]),
                'project_number' => $this->ids->next('project'),
                'status' => $initial,
                'original_planned_end_date' => $data['planned_end_date'] ?? null,
                'visibility' => $data['visibility'] ?? Project::VISIBILITY_UNIT,
                'created_by' => $actor->getKey(),
            ]);

            // The owner and the lead are already involved; they are not repeated as members.
            $memberIds
                ->reject(fn (int $id) => $id === (int) $project->owner_user_id || $id === (int) $project->lead_user_id)
                ->each(fn (int $id) => $project->members()->create(['user_id' => $id, 'added_by' => $actor->getKey()]));

            $this->syncParticipants($project, $participatingUnitIds->all(), $actor);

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

            $dirty = $project->isDirty();

            if ($dirty) {
                $project->save();

                // Tasks take their unit from the project, so access to them follows the project when it moves.
                if ($project->wasChanged('organizational_unit_id')) {
                    Task::query()->where('project_id', $project->id)->update(['organizational_unit_id' => $project->organizational_unit_id]);
                    // The owning organization is never also a participant.
                    $project->participatingOrganizations()->where('organizational_unit_id', $project->organizational_unit_id)->delete();
                }
            }

            // Participation is saved on its own: changing only the participating organizations must work.
            $participationChanged = array_key_exists('participating_unit_ids', $data)
                && $this->syncParticipants($project, $participatingUnitIds->all(), $actor);

            if ($dirty) {
                $this->audit->record('project.updated', $project, $before, $this->snapshot($project), null, $actor);
            }

            if ($dirty || $participationChanged) {
                $this->resolver->flush();
            }

            return $project;
        });
    }

    /**
     * Makes the participating organizations of the project exactly $unitIds (the owning organization is
     * skipped). Existing rows keep their role and who added them.
     *
     * @param  list<int>  $unitIds
     * @return bool whether anything changed
     */
    private function syncParticipants(Project $project, array $unitIds, User $actor): bool
    {
        $wanted = collect($unitIds)->map(fn ($id) => (int) $id)->reject(fn (int $id) => $id === (int) $project->organizational_unit_id)->unique()->values();
        $current = $project->participatingOrganizations()->pluck('organizational_unit_id')->map(fn ($id) => (int) $id);

        $added = $wanted->diff($current)->values();
        $removed = $current->diff($wanted)->values();

        if ($added->isEmpty() && $removed->isEmpty()) {
            return false;
        }

        if ($removed->isNotEmpty()) {
            $project->participatingOrganizations()->whereIn('organizational_unit_id', $removed)->delete();
        }

        $added->each(fn (int $id) => $project->participatingOrganizations()->create([
            'organizational_unit_id' => $id,
            'role' => ProjectOrganization::PARTICIPANT,
            'added_by' => $actor->getKey(),
        ]));

        $this->audit->record('project.participation_changed', $project, ['organizational_unit_ids' => $current->all()], ['organizational_unit_ids' => $wanted->all()], null, $actor);

        return true;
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

        if (in_array($to, Status::reasonRequiredKeys('project', (array) config('projects.statuses.reason_required', [])), true) && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages(['reason' => 'Please give a reason for this status change.']);
        }

        // Requirements an administrator configured on this transition (workflow rules): required
        // fields, and the permission that approves it, checked within this project's reach.
        $this->statuses->assertRequirements(
            'project',
            $from,
            $to,
            ['reason' => $reason, 'lead_user_id' => $project->lead_user_id],
            can: fn (string $permission): bool => $this->access->allows($actor, $permission, $project),
        );

        $this->workflow->assertTransition('project', $from, $to, [
            'lead_user_id' => $project->lead_user_id,
            'organizational_unit_id' => $project->organizational_unit_id,
        ]);

        $completed = (string) config('projects.statuses.completed');

        if (in_array($to, Status::gatedKeys('project', (array) config('projects.statuses.gated_by_dependencies', [])), true)) {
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
            $openTasks = $project->tasks()->whereNotIn('status', Status::closedKeys('task', (array) config('tasks.statuses.closed', [])))->count();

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

        $project = DB::transaction(function () use ($project, $from, $to, $reason, $actor, $completed): Project {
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

        if (in_array($to, ['at_risk', 'on_hold'], true) && $from !== $to) {
            $this->notifier->projectAtRiskOrHold($project);
        }

        if ($from !== $to) {
            app(ProjectTaskEscalationService::class)
                ->notifyOnProjectStatusChanged($project, $from, $to, $actor);
        }

        $this->workflow->afterTransition('project', $project, $from, $to, $actor, ['reason' => $reason]);

        return $project;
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

        // Outside the widest reach, people can only be added from the owning and participating
        // organizations, so a manager cannot pull in anyone from any department.
        if (! $this->resolver->reach($actor, 'projects.manage_members')->unrestricted
            && ! in_array($userId, $this->access->eligibleMemberIds($project), true)) {
            throw ValidationException::withMessages(['user_id' => 'That person does not belong to the owning organization or a participating organization of this project.']);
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
     * @param  array{title: string, description?: ?string, due_date?: ?string, status?: ?string, sort_order?: ?int, progress_weight?: float|int|string|null}  $data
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
                'progress_weight' => $data['progress_weight'] ?? $milestone->progress_weight ?? 1,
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
            ->whereNotIn('status', Status::closedKeys('task', (array) config('tasks.statuses.closed', [])))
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
     * @param  array{title: string, description?: ?string, due_date?: ?string, status?: ?string, milestone_id?: int|string|null, progress_weight?: float|int|string|null}  $data
     */
    public function saveDeliverable(Project $project, ?ProjectDeliverable $deliverable, array $data, User $actor): ProjectDeliverable
    {
        $this->assertEditable($project);

        $milestoneId = $this->blankToNull($data['milestone_id'] ?? null);

        if ($milestoneId !== null && ! $project->milestones()->whereKey($milestoneId)->exists()) {
            throw ValidationException::withMessages(['milestone_id' => 'That milestone does not belong to this project.']);
        }

        $previousStatus = $deliverable?->status;

        $deliverable = DB::transaction(function () use ($project, $deliverable, $data, $milestoneId, $actor): ProjectDeliverable {
            $isNew = $deliverable === null;
            $deliverable ??= new ProjectDeliverable(['project_id' => $project->id]);
            $status = $data['status'] ?? $deliverable->status ?? ProjectDeliverable::PENDING;

            $deliverable->fill([
                'title' => $data['title'],
                'description' => $this->blankToNull($data['description'] ?? null),
                'due_date' => $this->blankToNull($data['due_date'] ?? null),
                'milestone_id' => $milestoneId,
                'status' => $status,
                'progress_weight' => $data['progress_weight'] ?? $deliverable->progress_weight ?? 1,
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

        if ($deliverable->status === ProjectDeliverable::DELIVERED && $previousStatus !== ProjectDeliverable::DELIVERED) {
            $this->notifier->deliverableAwaitingReview($project, $deliverable);
        }

        return $deliverable;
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

    // ------------------------------------------------------------------ risks

    /**
     * Raises or updates a risk. Every change is written to the risk's history; moving a risk to
     * Accepted or Closed is a decision and needs a note.
     *
     * @param  array<string, mixed>  $data  validated risk fields plus optional status and note
     */
    public function saveRisk(Project $project, ?ProjectRisk $risk, array $data, User $actor): ProjectRisk
    {
        $this->assertNotArchived($project);

        if ($risk !== null && (int) $risk->project_id !== (int) $project->getKey()) {
            throw new DomainException('That risk does not belong to this project.');
        }

        $ownerId = $this->blankToNull($data['owner_user_id'] ?? null);

        if ($ownerId !== null) {
            $this->assertActiveUser($ownerId, 'owner_user_id');

            $owner = User::query()->find($ownerId);

            if ($owner === null || ! $this->access->canContribute($owner, $project)) {
                throw ValidationException::withMessages(['owner_user_id' => 'A risk owner must be the project owner, lead, a member or someone from a participating organization.']);
            }
        }

        $note = isset($data['note']) ? trim((string) $data['note']) : null;
        $note = $note === '' ? null : $note;

        return DB::transaction(function () use ($project, $risk, $data, $ownerId, $note, $actor): ProjectRisk {
            $isNew = $risk === null;
            $risk ??= new ProjectRisk(['project_id' => $project->id, 'created_by' => $actor->getKey()]);

            $fromStatus = $isNew ? null : (string) $risk->status;
            $status = (string) ($data['status'] ?? $risk->status ?? ProjectRisk::OPEN);
            $statusChanged = $fromStatus !== $status;

            if ($statusChanged && in_array($status, ProjectRisk::NOTE_REQUIRED, true) && $note === null) {
                throw ValidationException::withMessages(['note' => 'Please record why this risk is '.$status.'.']);
            }

            $oldScore = $isNew ? null : $risk->score();

            $risk->fill([
                ...collect(Arr::only($data, self::RISK_FIELDS))->map(fn ($value) => $this->blankToNull($value))->all(),
                'owner_user_id' => array_key_exists('owner_user_id', $data) ? $ownerId : $risk->owner_user_id,
                'status' => $status,
                'updated_by' => $actor->getKey(),
            ]);

            $risk->closed_at = $status === ProjectRisk::CLOSED ? ($risk->closed_at ?? now()) : null;

            $changed = $risk->getDirty();
            $risk->save();

            $event = match (true) {
                $isNew => 'raised',
                $statusChanged => 'status_changed',
                $oldScore !== $risk->score() => 'reassessed',
                default => 'updated',
            };

            if ($isNew || $changed !== []) {
                ProjectRiskHistory::query()->create([
                    'project_risk_id' => $risk->id,
                    'event' => $event,
                    'from_status' => $fromStatus,
                    'to_status' => $status,
                    'score' => $risk->score(),
                    'note' => $note,
                    'changed_by' => $actor->getKey(),
                ]);

                $this->audit->record(
                    'project.risk_'.($isNew ? 'created' : ($statusChanged ? 'status_changed' : 'updated')),
                    $project,
                    $isNew ? null : ['risk' => $risk->title, 'status' => $fromStatus, 'score' => $oldScore],
                    ['risk' => $risk->title, 'status' => $status, 'score' => $risk->score(), 'severity' => $risk->severity()],
                    $note,
                    $actor,
                );
            }

            return $risk;
        });
    }

    public function archiveRisk(Project $project, ProjectRisk $risk, User $actor): void
    {
        $this->assertNotArchived($project);

        if ((int) $risk->project_id !== (int) $project->getKey()) {
            throw new DomainException('That risk does not belong to this project.');
        }

        DB::transaction(function () use ($project, $risk, $actor): void {
            ProjectRiskHistory::query()->create([
                'project_risk_id' => $risk->id,
                'event' => 'archived',
                'from_status' => $risk->status,
                'to_status' => $risk->status,
                'score' => $risk->score(),
                'changed_by' => $actor->getKey(),
            ]);

            $risk->delete();

            $this->audit->record('project.risk_archived', $project, ['risk' => $risk->title], null, null, $actor);
        });
    }

    // ----------------------------------------------------------- scope changes

    /**
     * @param  array<string, mixed>  $data  title, description, business_justification, requested_planned_end_date and the impact texts
     */
    public function requestScopeChange(Project $project, array $data, User $actor): ProjectScopeChange
    {
        $this->assertEditable($project);

        $change = DB::transaction(function () use ($project, $data, $actor): ProjectScopeChange {
            $change = $project->scopeChanges()->create([
                ...collect(Arr::only($data, [
                    'title', 'description', 'business_justification', 'requested_planned_end_date',
                    ...array_keys(ProjectScopeChange::IMPACTS),
                ]))->map(fn ($value) => $this->blankToNull($value))->all(),
                'status' => ProjectScopeChange::PENDING,
                'requested_by' => $actor->getKey(),
            ]);

            $this->audit->record('project.scope_change_requested', $project, null, ['scope_change' => $change->title], null, $actor);

            return $change;
        });

        $this->notifier->scopeChangeRequested($project, $change);

        return $change;
    }

    /** The requester takes a pending request back. */
    public function withdrawScopeChange(Project $project, ProjectScopeChange $change, User $actor): ProjectScopeChange
    {
        $this->assertEditable($project);

        return DB::transaction(function () use ($project, $change, $actor): ProjectScopeChange {
            $change = $this->lockedPendingChange($project, $change);

            $change->forceFill(['status' => ProjectScopeChange::WITHDRAWN, 'decided_by' => $actor->getKey(), 'decided_at' => now()])->save();

            $this->audit->record('project.scope_change_withdrawn', $project, null, ['scope_change' => $change->title], null, $actor);

            return $change;
        });
    }

    /**
     * Approves or rejects a pending scope change. Whoever raised it cannot decide it (unless
     * config projects.scope_changes.allow_self_approval is switched on). Approving a change that asks
     * for a new planned end date moves the project's end date and keeps the original as the baseline.
     */
    public function decideScopeChange(Project $project, ProjectScopeChange $change, bool $approve, ?string $note, User $actor): ProjectScopeChange
    {
        $this->assertEditable($project);

        $note = $note === null ? null : trim($note);
        $note = $note === '' ? null : $note;

        if (! $approve && $note === null) {
            throw ValidationException::withMessages(['decision_note' => 'Please explain why the change is rejected.']);
        }

        return DB::transaction(function () use ($project, $change, $approve, $note, $actor): ProjectScopeChange {
            $change = $this->lockedPendingChange($project, $change);

            if ((int) $change->requested_by === (int) $actor->getKey() && ! config('projects.scope_changes.allow_self_approval', false)) {
                throw ValidationException::withMessages(['decision' => 'You cannot decide on a scope change you requested yourself.']);
            }

            $change->forceFill([
                'status' => $approve ? ProjectScopeChange::APPROVED : ProjectScopeChange::REJECTED,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            if ($approve && $change->requested_planned_end_date !== null) {
                $before = (string) $project->planned_end_date?->toDateString();

                $project->original_planned_end_date ??= $project->planned_end_date;
                $project->planned_end_date = $change->requested_planned_end_date->toDateString();
                $project->save();

                $change->applied_at = now();

                $this->audit->record('project.planned_end_date_changed_by_scope', $project, ['planned_end_date' => $before], ['planned_end_date' => $project->planned_end_date->toDateString()], $note, $actor);
            }

            $change->save();

            $this->audit->record('project.scope_change_'.($approve ? 'approved' : 'rejected'), $project, null, ['scope_change' => $change->title], $note, $actor);

            return $change;
        });
    }

    private function lockedPendingChange(Project $project, ProjectScopeChange $change): ProjectScopeChange
    {
        $locked = ProjectScopeChange::query()
            ->where('project_id', $project->getKey())
            ->lockForUpdate()
            ->find($change->getKey());

        if ($locked === null) {
            throw new DomainException('That scope change does not belong to this project.');
        }

        if (! $locked->isPending()) {
            throw new DomainException('This scope change has already been decided.');
        }

        return $locked;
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
        $closed = Status::closedKeys('task', (array) config('tasks.statuses.closed', []));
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
            ->whereNotIn('status', Status::closedKeys('task', (array) config('tasks.statuses.closed', [])))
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
