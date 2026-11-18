<?php

namespace App\Services\Calendar;

use App\Authorization\AccessResolver;
use App\Models\Activity;
use App\Models\EmployeeProfile;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CalendarService
{
    public function __construct(private readonly AccessResolver $resolver) {}

    /**
     * @param  list<string>  $types
     * @return list<array<string, mixed>>
     */
    public function getEventsForUser(User $user, Carbon $start, Carbon $end, array $types = [], ?User $actor = null): array
    {
        $viewer = $actor ?? $user;
        $events = collect();
        $includeAll = empty($types);

        if ($includeAll || in_array('activities', $types, true)) {
            $events = $events->concat($this->getActivityEvents($user, $start, $end, $viewer));
        }

        if ($includeAll || in_array('meetings', $types, true)) {
            $events = $events->concat($this->getMeetingEvents($user, $start, $end, $viewer));
        }

        if ($includeAll || in_array('tasks', $types, true)) {
            $events = $events->concat($this->getTaskEvents($user, $start, $end, $viewer));
        }

        if ($includeAll || in_array('tickets', $types, true)) {
            $events = $events->concat($this->getTicketEvents($user, $start, $end, $viewer));
        }

        if ($includeAll || in_array('leaves', $types, true)) {
            $events = $events->concat($this->getLeaveEvents($user, $start, $end, $viewer));
        }

        if ($includeAll || in_array('holidays', $types, true)) {
            $events = $events->concat($this->getHolidayEvents($start, $end));
        }

        return $events->sortBy('start')->values()->all();
    }

    /**
     * Resolve all user IDs whose calendar the given actor has authority to view.
     *
     * @return list<int>
     */
    public function resolveViewableUserIds(User $actor): array
    {
        // 1. Company Administrator authority: unrestricted company-wide view.
        // Governed by permission capability rather than hardcoded role strings.
        $isCompanyAdmin = $actor->can('roles.manage_permissions')
            || ($actor->can('roles.assign') && $actor->can('system_settings.update'));

        if ($isCompanyAdmin) {
            return User::query()
                ->whereNull('deactivated_at')
                ->where('id', '!=', $actor->id)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $userIds = collect();
        $profile = EmployeeProfile::where('user_id', $actor->id)->first();

        // 2. Manager authority: strictly people they manage (direct & indirect reporting subordinates)
        if ($profile !== null) {
            $allSubordinateProfileIds = [];
            $frontier = [$profile->id];
            while (! empty($frontier)) {
                $next = EmployeeProfile::query()
                    ->whereIn('reporting_manager_id', $frontier)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $frontier = array_values(array_diff($next, $allSubordinateProfileIds));
                $allSubordinateProfileIds = array_merge($allSubordinateProfileIds, $frontier);
            }

            if (! empty($allSubordinateProfileIds)) {
                $subordinateUserIds = EmployeeProfile::query()
                    ->whereIn('id', $allSubordinateProfileIds)
                    ->whereNotNull('user_id')
                    ->pluck('user_id')
                    ->map(fn ($id) => (int) $id);
                $userIds = $userIds->merge($subordinateUserIds);
            }
        }

        // 3. Project leader / Project owner authority: strictly members of projects they lead or own
        $ledProjectIds = Project::query()
            ->where(function (Builder $q) use ($actor) {
                $q->where('lead_user_id', $actor->id)
                    ->orWhere('owner_user_id', $actor->id);
            })
            ->pluck('id');

        if ($ledProjectIds->isNotEmpty()) {
            $projectMemberUserIds = ProjectMember::query()
                ->whereIn('project_id', $ledProjectIds)
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id);
            $userIds = $userIds->merge($projectMemberUserIds);
        }

        return $userIds
            ->unique()
            ->filter(fn ($id) => (int) $id !== (int) $actor->id)
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array{id: int, name: string, email: string, job_title: string, unit_name: string}>
     */
    public function getViewableUsersFor(User $actor): Collection
    {
        $ids = $this->resolveViewableUserIds($actor);

        if (empty($ids)) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $ids)
            ->whereNull('deactivated_at')
            ->with(['employeeProfile.organizationalUnit:id,name'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => (int) $u->id,
                'name' => (string) $u->name,
                'email' => (string) $u->email,
                'job_title' => (string) ($u->employeeProfile?->job_title ?? ''),
                'unit_name' => (string) ($u->employeeProfile?->organizationalUnit?->name ?? ''),
            ]);
    }

    public function canViewCalendarOf(User $actor, User $target): bool
    {
        if ((int) $actor->id === (int) $target->id) {
            return true;
        }

        return in_array((int) $target->id, $this->resolveViewableUserIds($actor), true);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function getActivityEvents(User $user, Carbon $start, Carbon $end, User $viewer): Collection
    {
        $userId = $user->id;
        $canViewCrmActivities = $this->resolver->capable($viewer, 'crm_activities.view', includeImplied: false);

        return Activity::query()
            ->where(function (Builder $q) use ($userId): void {
                $q->where('owner_id', $userId)
                    ->orWhere('assigned_to_id', $userId)
                    ->orWhere('performed_by_user_id', $userId)
                    ->orWhereHas('participants', fn (Builder $pq) => $pq->where('users.id', $userId));
            })
            ->where(function (Builder $q) use ($start, $end): void {
                $q->whereBetween('starts_at', [$start, $end])
                    ->orWhereBetween('due_at', [$start, $end]);
            })
            ->with([
                'owner:id,name',
                'assignedTo:id,name',
                'links.customer:id,organization_id,contact_id,number,party_type',
                'links.customer.organization:id,name',
                'links.contact:id,first_name,last_name',
                'links.organization:id,name',
                'links.lead:id,first_name,last_name,number',
                'participants:id,name',
            ])
            ->get()
            ->map(function (Activity $a) use ($canViewCrmActivities): array {
                $startTime = $a->starts_at ?? $a->due_at;
                $endTime = $a->ends_at ?? ($a->starts_at && $a->duration_minutes ? $a->starts_at->copy()->addMinutes($a->duration_minutes) : null);
                $typeStr = $a->type?->value ?? 'activity';

                $relatedName = null;
                if ($a->links->isNotEmpty()) {
                    $link = $a->links->first();
                    $relatedName = $link?->customer?->displayName()
                        ?? $link?->organization?->name
                        ?? $link?->contact?->fullName()
                        ?? $link?->lead?->fullName();
                }

                $assignedNames = $a->participants->pluck('name')->filter()->unique()->implode(', ');
                if (empty($assignedNames)) {
                    $assignedNames = $a->assignedTo?->name;
                }

                return [
                    'id' => 'activity_'.$a->id,
                    'source_id' => $a->id,
                    'source_type' => 'activity',
                    'title' => $a->subject ?: ucfirst($typeStr),
                    'type' => 'activity',
                    'sub_type' => $typeStr,
                    'status' => $a->status?->value ?? 'scheduled',
                    'date' => $startTime?->toDateString(),
                    'start' => $startTime?->toIso8601String(),
                    'end' => $endTime?->toIso8601String(),
                    'all_day' => false,
                    'description' => $a->body ?: $a->agenda,
                    'location' => $a->location ?: $a->meeting_url,
                    'url' => $canViewCrmActivities ? '/crm/activities/'.$a->id : null,
                    'meta' => [
                        'activity_number' => $a->number,
                        'meeting_mode' => $a->meeting_mode,
                        'related_name' => $relatedName,
                        'school_name' => $relatedName,
                        'owner_name' => $a->owner?->name,
                        'assigned_name' => $assignedNames,
                        'assigned_by' => $a->owner?->name,
                        'created_at' => $a->created_at?->toIso8601String(),
                        'updated_at' => $a->updated_at?->toIso8601String(),
                        'updated_by_name' => $a->owner?->name,
                    ],
                ];
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function getMeetingEvents(User $user, Carbon $start, Carbon $end, User $viewer): Collection
    {
        $userId = $user->id;
        $canViewMeetings = $this->resolver->capable($viewer, 'meetings.view', includeImplied: false);

        return Meeting::query()
            ->where(function (Builder $q) use ($userId): void {
                $q->where('organizer_user_id', $userId)
                    ->orWhere('created_by', $userId)
                    ->orWhereHas('participants', fn (Builder $pq) => $pq->where('user_id', $userId));
            })
            ->whereBetween('starts_at', [$start, $end])
            ->with([
                'project:id,project_number,name',
                'organizer:id,name',
                'creator:id,name',
                'organization:id,name',
                'customer:id,organization_id,contact_id,number,party_type',
                'customer.organization:id,name',
                'lead:id,first_name,last_name,company_name',
                'participants.user:id,name',
            ])
            ->get()
            ->map(function (Meeting $m) use ($canViewMeetings): array {
                $schoolName = $m->organization?->name
                    ?? $m->customer?->displayName()
                    ?? $m->lead?->company_name
                    ?? $m->project?->name;

                $assignedNames = $m->participants->pluck('user.name')->filter()->unique()->implode(', ');

                return [
                    'id' => 'meeting_'.$m->id,
                    'source_id' => $m->id,
                    'source_type' => 'meeting',
                    'title' => $m->title,
                    'type' => 'meeting',
                    'sub_type' => 'meeting',
                    'status' => $m->status,
                    'date' => $m->starts_at?->toDateString(),
                    'start' => $m->starts_at?->toIso8601String(),
                    'end' => $m->ends_at?->toIso8601String(),
                    'all_day' => false,
                    'description' => $m->description ?: $m->agenda,
                    'location' => $m->location,
                    'url' => $canViewMeetings ? '/meetings/'.$m->id : null,
                    'meta' => [
                        'meeting_number' => $m->meeting_number,
                        'project_name' => $m->project?->name,
                        'organizer_name' => $m->organizer?->name,
                        'school_name' => $schoolName,
                        'assigned_name' => $assignedNames ?: ($m->organizer?->name),
                        'assigned_by' => $m->organizer?->name ?? $m->creator?->name,
                        'created_at' => $m->created_at?->toIso8601String(),
                        'updated_at' => $m->updated_at?->toIso8601String(),
                        'updated_by_name' => $m->organizer?->name ?? $m->creator?->name,
                    ],
                ];
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function getTaskEvents(User $user, Carbon $start, Carbon $end, User $viewer): Collection
    {
        $userId = $user->id;
        $canViewTasks = $this->resolver->capable($viewer, 'tasks.view', includeImplied: false);

        return Task::query()
            ->where(function (Builder $q) use ($userId): void {
                $q->where('assignee_user_id', $userId)
                    ->orWhere('owner_user_id', $userId)
                    ->orWhereHas('collaborators', fn (Builder $cq) => $cq->where('users.id', $userId));
            })
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])
            ->with(['project:id,project_number,name'])
            ->get()
            ->map(fn (Task $t): array => [
                'id' => 'task_'.$t->id,
                'source_id' => $t->id,
                'source_type' => 'task',
                'title' => $t->title,
                'type' => 'task',
                'sub_type' => 'task_deadline',
                'status' => $t->status,
                'date' => $t->due_date?->toDateString(),
                'start' => $t->due_date?->startOfDay()->toIso8601String(),
                'end' => $t->due_date?->endOfDay()->toIso8601String(),
                'all_day' => true,
                'description' => $t->description,
                'location' => null,
                'url' => $canViewTasks ? '/tasks/'.$t->id : null,
                'meta' => [
                    'task_number' => $t->task_number,
                    'priority' => $t->priority,
                    'project_name' => $t->project?->name,
                ],
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function getTicketEvents(User $user, Carbon $start, Carbon $end, User $viewer): Collection
    {
        $userId = $user->id;
        $canViewHostTickets = $this->resolver->capable($viewer, 'tickets.view', includeImplied: false);
        $canViewCrmTickets = $this->resolver->capable($viewer, 'crm_customers.view', includeImplied: false);

        return Ticket::query()
            ->where(function (Builder $q) use ($userId): void {
                $q->where('owner_user_id', $userId)
                    ->orWhere('reporter_user_id', $userId)
                    ->orWhereHas('assignees', fn (Builder $aq) => $aq->where('users.id', $userId));
            })
            ->where(function (Builder $q) use ($start, $end): void {
                $q->whereBetween('resolution_due_at', [$start, $end])
                    ->orWhereBetween('target_resolution_on', [$start->toDateString(), $end->toDateString()])
                    ->orWhereBetween('first_response_due_at', [$start, $end]);
            })
            ->with(['customer', 'crmMeta.organization:id,name'])
            ->get()
            ->map(function (Ticket $t) use ($canViewHostTickets, $canViewCrmTickets): array {
                $due = $t->resolution_due_at ?? ($t->target_resolution_on ? Carbon::parse($t->target_resolution_on) : $t->first_response_due_at);
                $client = $t->customer?->displayName() ?? $t->crmMeta?->organization?->name;

                $ticketUrl = null;
                if ($canViewHostTickets) {
                    $ticketUrl = '/tickets/'.$t->id;
                } elseif ($canViewCrmTickets && ($t->customer_id !== null || $t->crmMeta !== null)) {
                    $ticketUrl = '/crm/tickets/'.$t->id;
                }

                return [
                    'id' => 'ticket_'.$t->id,
                    'source_id' => $t->id,
                    'source_type' => 'ticket',
                    'title' => $t->title,
                    'type' => 'ticket',
                    'sub_type' => 'ticket_sla',
                    'status' => $t->status,
                    'date' => $due?->toDateString(),
                    'start' => $due?->toIso8601String(),
                    'end' => null,
                    'all_day' => $t->resolution_due_at === null,
                    'description' => $t->description,
                    'location' => null,
                    'url' => $ticketUrl,
                    'meta' => [
                        'ticket_number' => $t->ticket_number,
                        'priority' => $t->priority,
                        'severity' => $t->severity,
                        'client' => $client,
                        'sla_status' => $t->sla_status,
                    ],
                ];
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function getLeaveEvents(User $user, Carbon $start, Carbon $end, User $viewer): Collection
    {
        $canViewLeaves = $this->resolver->capable($viewer, 'employees.view', includeImplied: false)
            || (int) $viewer->id === (int) $user->id;

        return LeaveRequest::query()
            ->where('requested_by', $user->id)
            ->where('status', 'approved')
            ->where(function (Builder $q) use ($start, $end): void {
                $q->where('start_date', '<=', $end->toDateString())
                    ->where('end_date', '>=', $start->toDateString());
            })
            ->with('type:id,name')
            ->get()
            ->map(fn (LeaveRequest $l): array => [
                'id' => 'leave_'.$l->id,
                'source_id' => $l->id,
                'source_type' => 'leave',
                'title' => 'Leave: '.($l->type?->name ?? 'Approved Leave'),
                'type' => 'leave',
                'sub_type' => 'time_off',
                'status' => $l->status,
                'date' => $l->start_date?->toDateString(),
                'start' => $l->start_date?->startOfDay()->toIso8601String(),
                'end' => $l->end_date?->endOfDay()->toIso8601String(),
                'all_day' => true,
                'description' => $l->reason,
                'location' => null,
                'url' => $canViewLeaves ? '/leave/'.$l->id : null,
                'meta' => [
                    'days' => $l->days,
                ],
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function getHolidayEvents(Carbon $start, Carbon $end): Collection
    {
        return Holiday::query()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->map(fn (Holiday $h): array => [
                'id' => 'holiday_'.$h->id,
                'source_id' => $h->id,
                'source_type' => 'holiday',
                'title' => 'Holiday: '.$h->name,
                'type' => 'holiday',
                'sub_type' => 'holiday',
                'status' => 'holiday',
                'date' => $h->date?->toDateString(),
                'start' => $h->date?->startOfDay()->toIso8601String(),
                'end' => $h->date?->endOfDay()->toIso8601String(),
                'all_day' => true,
                'description' => 'Company Holiday',
                'location' => null,
                'url' => null,
                'meta' => [],
            ]);
    }
}
