<?php

namespace App\Services\Meetings;

use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MeetingAgendaItem;
use App\Models\MeetingAttachment;
use App\Models\MeetingNote;
use App\Models\MeetingParticipant;
use App\Models\MeetingStatusHistory;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use App\Services\Notifications\OperationalNotifier;
use App\Services\Projects\ProjectAccess;
use App\Services\StatusTransitions;
use App\Services\Tasks\TaskService;
use App\Services\Workflow\WorkflowEngine;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MeetingService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly StatusTransitions $statuses,
        private readonly AuditTrail $audit,
        private readonly ProjectAccess $projectAccess,
        private readonly TaskService $tasks,
        private readonly WorkflowEngine $workflow,
        private readonly OperationalNotifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Meeting
    {
        $this->assertExactlyOneScope($data);
        $this->normalizeTimes($data);

        $project = empty($data['project_id']) ? null : Project::query()->findOrFail($data['project_id']);

        if ($project !== null) {
            if (! $this->projectAccess->allows($actor, 'projects.view', $project)) {
                throw ValidationException::withMessages(['project_id' => 'You cannot schedule a meeting for a project you cannot see.']);
            }
            $data['organizational_unit_id'] = $project->organizational_unit_id;
        }

        $initial = $this->statuses->initial('meeting');
        $organizerId = (int) ($data['organizer_user_id'] ?? $actor->getKey());
        $attendeeIds = $this->collectAttendeeIds($data['participants'] ?? [], $organizerId);

        $this->assertNoScheduleConflicts($data['starts_at'], $data['ends_at'], $attendeeIds);

        $meeting = DB::transaction(function () use ($data, $actor, $project, $initial, $organizerId): Meeting {
            $meeting = Meeting::query()->create([
                'meeting_number' => $this->ids->next('meeting'),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'] ?? null,
                'location' => $data['location'] ?? null,
                'organizational_unit_id' => $project?->organizational_unit_id ?? ($data['organizational_unit_id'] ?? null),
                'project_id' => $project?->id,
                'crm_context_type' => $data['crm_context_type'] ?? null,
                'lead_id' => ! empty($data['lead_id']) ? (int) $data['lead_id'] : null,
                'organization_id' => ! empty($data['organization_id']) ? (int) $data['organization_id'] : null,
                'customer_id' => ! empty($data['customer_id']) ? (int) $data['customer_id'] : null,
                'organizer_user_id' => $organizerId,
                'agenda' => $data['agenda'] ?? null,
                'notes' => null,
                'decisions' => $data['decisions'] ?? null,
                'status' => $initial,
                'created_by' => $actor->getKey(),
            ]);

            if (! empty($data['attachments']) && is_array($data['attachments'])) {
                foreach ($data['attachments'] as $file) {
                    if ($file instanceof UploadedFile) {
                        $this->addAttachment($meeting, $file, $file->getClientOriginalName(), $actor);
                    }
                }
            }

            MeetingStatusHistory::query()->create([
                'meeting_id' => $meeting->id,
                'from_status' => null,
                'to_status' => $initial,
                'changed_by' => $actor->getKey(),
            ]);

            $this->syncParticipants($meeting, $data['participants'] ?? [], $organizerId);
            $this->seedAgendaFromLegacyText($meeting, $data['agenda'] ?? null, $data['decisions'] ?? null);

            // Notes typed on the schedule form become the first note of the meeting (shown in the notes table).
            if (filled($data['notes'] ?? null)) {
                MeetingNote::query()->create([
                    'meeting_id' => $meeting->id,
                    'author_user_id' => $actor->getKey(),
                    'title' => null,
                    'body' => $data['notes'],
                ]);
            }

            $this->audit->record('meeting.created', $meeting, null, ['number' => $meeting->meeting_number], null, $actor);

            return $meeting->load(['participants.user', 'actionItems', 'agendaItems']);
        });

        $this->notifyAssignedParticipants($meeting, $actor, isUpdate: false);

        return $meeting;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Meeting $meeting, array $data, User $actor): Meeting
    {
        if ($meeting->isCancelled()) {
            throw new DomainException('A cancelled meeting cannot be edited.');
        }

        if (array_key_exists('organizational_unit_id', $data) || array_key_exists('project_id', $data) || array_key_exists('crm_context_type', $data)) {
            $merged = [
                'organizational_unit_id' => array_key_exists('organizational_unit_id', $data)
                    ? $data['organizational_unit_id']
                    : $meeting->organizational_unit_id,
                'project_id' => array_key_exists('project_id', $data)
                    ? $data['project_id']
                    : $meeting->project_id,
                'crm_context_type' => array_key_exists('crm_context_type', $data)
                    ? $data['crm_context_type']
                    : $meeting->crm_context_type,
                'lead_id' => array_key_exists('lead_id', $data)
                    ? $data['lead_id']
                    : $meeting->lead_id,
                'organization_id' => array_key_exists('organization_id', $data)
                    ? $data['organization_id']
                    : $meeting->organization_id,
                'customer_id' => array_key_exists('customer_id', $data)
                    ? $data['customer_id']
                    : $meeting->customer_id,
            ];
            $this->assertExactlyOneScope($merged);

            $project = empty($merged['project_id']) ? null : Project::query()->findOrFail($merged['project_id']);

            if ($project !== null) {
                if (! $this->projectAccess->allows($actor, 'projects.view', $project)) {
                    throw ValidationException::withMessages(['project_id' => 'You cannot schedule a meeting for a project you cannot see.']);
                }
                $data['organizational_unit_id'] = $project->organizational_unit_id;
                $data['project_id'] = $project->id;
                $data['crm_context_type'] = null;
                $data['lead_id'] = null;
                $data['organization_id'] = null;
                $data['customer_id'] = null;
            } elseif (! empty($merged['crm_context_type']) || ! empty($merged['lead_id']) || ! empty($merged['organization_id']) || ! empty($merged['customer_id'])) {
                $data['project_id'] = null;
                $data['organizational_unit_id'] = null;
                $data['crm_context_type'] = $merged['crm_context_type'] ?? null;
                $data['lead_id'] = ! empty($merged['lead_id']) ? (int) $merged['lead_id'] : null;
                $data['organization_id'] = ! empty($merged['organization_id']) ? (int) $merged['organization_id'] : null;
                $data['customer_id'] = ! empty($merged['customer_id']) ? (int) $merged['customer_id'] : null;
            } else {
                $data['project_id'] = null;
                $data['crm_context_type'] = null;
                $data['lead_id'] = null;
                $data['organization_id'] = null;
                $data['customer_id'] = null;
            }
        }

        if (isset($data['starts_at']) || isset($data['ends_at'])) {
            $data['starts_at'] ??= $meeting->starts_at?->toDateTimeString();
            $data['ends_at'] ??= $meeting->ends_at?->toDateTimeString();
            $this->normalizeTimes($data);
        }

        if (
            isset($data['starts_at'])
            || isset($data['ends_at'])
            || array_key_exists('participants', $data)
            || array_key_exists('organizer_user_id', $data)
        ) {
            $effectiveStart = $data['starts_at'] instanceof Carbon
                ? $data['starts_at']
                : Carbon::parse($data['starts_at'] ?? $meeting->starts_at);
            $effectiveEnd = array_key_exists('ends_at', $data)
                ? ($data['ends_at'] instanceof Carbon ? $data['ends_at'] : ($data['ends_at'] ? Carbon::parse($data['ends_at']) : null))
                : $meeting->ends_at;
            $organizerId = (int) ($data['organizer_user_id'] ?? $meeting->organizer_user_id);
            $participantRows = array_key_exists('participants', $data)
                ? ($data['participants'] ?? [])
                : $meeting->participants()->pluck('user_id')->map(fn ($id) => ['user_id' => $id])->all();

            $this->assertNoScheduleConflicts(
                $effectiveStart,
                $effectiveEnd,
                $this->collectAttendeeIds($participantRows, $organizerId),
                (int) $meeting->id,
            );
        }

        $meeting = DB::transaction(function () use ($meeting, $data, $actor): Meeting {
            $before = $meeting->only(['title', 'status', 'starts_at']);

            $meeting->fill(Arr::only($data, [
                'title', 'description', 'starts_at', 'ends_at', 'location',
                'organizational_unit_id', 'project_id', 'crm_context_type',
                'lead_id', 'organization_id', 'customer_id', 'organizer_user_id',
            ]));

            if ($meeting->isDirty()) {
                $meeting->save();
                $this->audit->record('meeting.updated', $meeting, $before, $meeting->only(['title', 'status', 'starts_at']), null, $actor);
            }

            if (array_key_exists('participants', $data)) {
                $this->syncParticipants($meeting, $data['participants'] ?? [], (int) $meeting->organizer_user_id);
            }

            return $meeting->fresh(['participants.user']);
        });

        $this->notifyAssignedParticipants($meeting, $actor, isUpdate: true);

        return $meeting;
    }

    /**
     * Replace the meeting agenda table. Each row is a topic with an optional decision.
     *
     * @param  array{items?: list<array{topic: string, decision?: string|null}>}  $data
     */
    public function updateNotes(Meeting $meeting, array $data, User $actor): Meeting
    {
        if (! $meeting->notesEditable()) {
            throw new DomainException('Notes cannot be edited for this meeting status.');
        }

        return DB::transaction(function () use ($meeting, $data, $actor): Meeting {
            /** @var list<array{topic: string, decision?: string|null}> $items */
            $items = array_values(array_filter(
                (array) ($data['items'] ?? []),
                fn (mixed $row): bool => is_array($row) && filled(trim((string) ($row['topic'] ?? ''))),
            ));

            $meeting->agendaItems()->delete();

            foreach ($items as $index => $row) {
                MeetingAgendaItem::query()->create([
                    'meeting_id' => $meeting->id,
                    'topic' => trim((string) $row['topic']),
                    'decision' => filled($row['decision'] ?? null) ? trim((string) $row['decision']) : null,
                    'sort_order' => $index,
                ]);
            }

            // Keep legacy text columns in sync for exports / older screens.
            $meeting->forceFill([
                'agenda' => collect($items)->pluck('topic')->map(fn ($topic) => trim((string) $topic))->implode("\n") ?: null,
                'decisions' => collect($items)
                    ->map(function (array $row): ?string {
                        $decision = trim((string) ($row['decision'] ?? ''));

                        return $decision === '' ? null : $decision;
                    })
                    ->filter()
                    ->implode("\n") ?: null,
            ])->save();

            $this->audit->record('meeting.notes_updated', $meeting, null, [
                'items' => count($items),
            ], null, $actor);

            return $meeting->fresh(['agendaItems']);
        });
    }

    private function seedAgendaFromLegacyText(Meeting $meeting, mixed $agenda, mixed $decisions): void
    {
        $topics = preg_split("/\r\n|\n|\r/", (string) ($agenda ?? '')) ?: [];
        $topics = array_values(array_filter(array_map('trim', $topics), fn (string $line): bool => $line !== ''));
        $decisionBlob = trim((string) ($decisions ?? ''));

        if ($topics === [] && $decisionBlob === '') {
            return;
        }

        if ($topics === []) {
            $topics = ['Outcomes'];
        }

        foreach ($topics as $index => $topic) {
            $decision = null;
            if ($decisionBlob !== '' && (count($topics) === 1 || $index === count($topics) - 1)) {
                $decision = $decisionBlob;
            }

            MeetingAgendaItem::query()->create([
                'meeting_id' => $meeting->id,
                'topic' => mb_substr($topic, 0, 255),
                'decision' => $decision,
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * @param  array{title?: string|null, body: string}  $data
     */
    public function addNote(Meeting $meeting, array $data, User $actor): MeetingNote
    {
        if (! $meeting->notesEditable()) {
            throw new DomainException('Notes cannot be added for this meeting status.');
        }

        return DB::transaction(function () use ($meeting, $data, $actor): MeetingNote {
            $note = MeetingNote::query()->create([
                'meeting_id' => $meeting->id,
                'author_user_id' => $actor->getKey(),
                'title' => filled($data['title'] ?? null) ? $data['title'] : null,
                'body' => $data['body'],
            ]);

            $this->audit->record('meeting.note_added', $meeting, null, ['note_id' => $note->id], null, $actor);

            return $note;
        });
    }

    /**
     * @param  array{title?: string|null, body: string}  $data
     */
    public function updateNote(MeetingNote $note, array $data, User $actor): MeetingNote
    {
        $meeting = $note->meeting;

        if (! $meeting->notesEditable()) {
            throw new DomainException('Notes cannot be edited for this meeting status.');
        }

        return DB::transaction(function () use ($meeting, $note, $data, $actor): MeetingNote {
            $note->fill([
                'title' => filled($data['title'] ?? null) ? $data['title'] : null,
                'body' => $data['body'],
            ]);

            if ($note->isDirty()) {
                $note->save();
                $this->audit->record('meeting.note_updated', $meeting, null, ['note_id' => $note->id], null, $actor);
            }

            return $note;
        });
    }

    public function deleteNote(MeetingNote $note, User $actor): void
    {
        $meeting = $note->meeting;

        if (! $meeting->notesEditable()) {
            throw new DomainException('Notes cannot be removed for this meeting status.');
        }

        $id = $note->id;
        $note->delete();
        $this->audit->record('meeting.note_removed', $meeting, ['note_id' => $id], null, null, $actor);
    }

    /**
     * @param  list<array{user_id: int, role?: string}>  $participants
     */
    public function syncParticipants(Meeting $meeting, array $participants, int $organizerId): void
    {
        $rows = [];

        foreach ($participants as $row) {
            $uid = (int) ($row['user_id'] ?? 0);

            if ($uid < 1) {
                continue;
            }

            $role = $row['role'] ?? MeetingParticipant::ROLE_REQUIRED;

            if (! in_array($role, (array) config('meetings.participant_roles'), true)) {
                $role = MeetingParticipant::ROLE_REQUIRED;
            }

            $rows[$uid] = ['user_id' => $uid, 'role' => $role];
        }

        $rows[$organizerId] = ['user_id' => $organizerId, 'role' => MeetingParticipant::ROLE_REQUIRED];

        $meeting->participants()->whereNotIn('user_id', array_keys($rows))->delete();

        foreach ($rows as $row) {
            MeetingParticipant::query()->updateOrCreate(
                ['meeting_id' => $meeting->id, 'user_id' => $row['user_id']],
                ['role' => $row['role']],
            );
        }
    }

    public function changeStatus(Meeting $meeting, string $to, ?string $reason, User $actor): Meeting
    {
        $from = $meeting->status;
        $this->statuses->assertAllowed('meeting', $from, $to);
        $this->workflow->assertTransition('meeting', $from, $to, [
            'organizer_user_id' => $meeting->organizer_user_id,
            'organizational_unit_id' => $meeting->organizational_unit_id,
        ]);

        if (in_array($to, (array) config('meetings.statuses.reason_required', []), true) && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for this status.']);
        }

        $meeting = DB::transaction(function () use ($meeting, $from, $to, $reason, $actor): Meeting {
            $meeting->forceFill(['status' => $to])->save();

            MeetingStatusHistory::query()->create([
                'meeting_id' => $meeting->id,
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $reason ?: null,
                'changed_by' => $actor->getKey(),
            ]);

            $this->audit->record('meeting.status_changed', $meeting, ['status' => $from], ['status' => $to, 'reason' => $reason], null, $actor);

            return $meeting;
        });

        $this->workflow->afterTransition('meeting', $meeting, $from, $to, $actor, ['reason' => $reason]);

        return $meeting;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveActionItem(Meeting $meeting, ?MeetingActionItem $item, array $data, User $actor): MeetingActionItem
    {
        if ($meeting->isCancelled()) {
            throw new DomainException('Action items cannot be changed on a cancelled meeting.');
        }

        return DB::transaction(function () use ($meeting, $item, $data, $actor): MeetingActionItem {
            $isNew = $item === null;
            $item ??= new MeetingActionItem(['meeting_id' => $meeting->id, 'status' => 'open']);

            $item->fill(Arr::only($data, [
                'title', 'notes', 'owner_user_id', 'due_date', 'sort_order',
            ]));

            if (isset($data['status']) && in_array($data['status'], (array) config('meetings.action_item_statuses'), true)) {
                $item->status = $data['status'];
            }

            if ($isNew) {
                $item->sort_order = $data['sort_order'] ?? $meeting->actionItems()->count();
            }

            $item->save();
            $this->audit->record($isNew ? 'meeting.action_item_added' : 'meeting.action_item_updated', $meeting, null, ['id' => $item->id], null, $actor);

            return $item;
        });
    }

    public function deleteActionItem(Meeting $meeting, MeetingActionItem $item, User $actor): void
    {
        if ($meeting->isCancelled()) {
            throw new DomainException('Action items cannot be changed on a cancelled meeting.');
        }

        if ((int) $item->meeting_id !== (int) $meeting->id) {
            throw new DomainException('That action item does not belong to this meeting.');
        }

        $item->delete();
        $this->audit->record('meeting.action_item_removed', $meeting, ['id' => $item->id], null, null, $actor);
    }

    public function promoteActionItemToTask(Meeting $meeting, MeetingActionItem $item, User $actor): Task
    {
        if ((int) $item->meeting_id !== (int) $meeting->id) {
            throw new DomainException('That action item does not belong to this meeting.');
        }

        if ($item->task_id !== null) {
            throw new DomainException('This action item is already linked to a task.');
        }

        if ($meeting->project_id === null && $meeting->organizational_unit_id === null) {
            throw new DomainException('The meeting needs a unit or project before creating a task.');
        }

        $due = $item->due_date?->toDateString() ?? now()->addDays(7)->toDateString();

        $task = $this->tasks->create([
            'title' => $item->title,
            'description' => $item->notes,
            'project_id' => $meeting->project_id,
            'organizational_unit_id' => $meeting->project_id ? null : $meeting->organizational_unit_id,
            'owner_user_id' => $actor->getKey(),
            'assignee_user_id' => $item->owner_user_id,
            'priority' => 'medium',
            'due_date' => $due,
            'start_date' => now()->toDateString(),
        ], $actor);

        $item->forceFill(['task_id' => $task->id])->save();
        $this->audit->record('meeting.action_item_promoted', $meeting, null, ['action_item_id' => $item->id, 'task_id' => $task->id], null, $actor);

        return $task;
    }

    public function addAttachment(Meeting $meeting, UploadedFile $file, string $title, User $actor): MeetingAttachment
    {
        if ($meeting->isCancelled()) {
            throw new DomainException('Attachments cannot be added to a cancelled meeting.');
        }

        $path = $file->store('meetings/'.$meeting->id, 'local');

        return DB::transaction(function () use ($meeting, $file, $title, $path, $actor): MeetingAttachment {
            $attachment = MeetingAttachment::query()->create([
                'meeting_id' => $meeting->id,
                'title' => $title,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize() ?: 0,
                'uploaded_by' => $actor->getKey(),
            ]);

            $this->audit->record('meeting.attachment_added', $meeting, null, ['attachment_id' => $attachment->id], null, $actor);

            return $attachment;
        });
    }

    public function removeAttachment(Meeting $meeting, MeetingAttachment $attachment, User $actor): void
    {
        if ((int) $attachment->meeting_id !== (int) $meeting->id) {
            throw new DomainException('That file does not belong to this meeting.');
        }

        $attachment->delete();
        $this->audit->record('meeting.attachment_removed', $meeting, ['attachment_id' => $attachment->id], null, null, $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertExactlyOneScope(array $data): void
    {
        $unit = ! empty($data['organizational_unit_id']);
        $project = ! empty($data['project_id']);
        $crm = ! empty($data['crm_context_type']) || ! empty($data['lead_id']) || ! empty($data['organization_id']) || ! empty($data['customer_id']);

        $count = ($unit ? 1 : 0) + ($project ? 1 : 0) + ($crm ? 1 : 0);

        if ($count !== 1) {
            throw ValidationException::withMessages([
                'organizational_unit_id' => 'Choose exactly one context: Department, Project, or CRM.',
                'project_id' => 'Choose exactly one context: Department, Project, or CRM.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function normalizeTimes(array &$data): void
    {
        if (empty($data['starts_at'])) {
            throw ValidationException::withMessages(['starts_at' => 'Choose when the meeting starts.']);
        }

        $start = Carbon::parse($data['starts_at']);
        $end = empty($data['ends_at']) ? null : Carbon::parse($data['ends_at']);

        if ($end !== null && $end->lt($start)) {
            throw ValidationException::withMessages(['ends_at' => 'The end time must be on or after the start.']);
        }

        $data['starts_at'] = $start;
        $data['ends_at'] = $end;
    }

    /**
     * Return all non-cancelled meetings on the given date involving any of the given users.
     *
     * @param  list<int>  $userIds
     * @return list<array{
     *     meeting_id: int,
     *     meeting_number: string|null,
     *     title: string,
     *     starts_at: string,
     *     ends_at: string,
     *     start_time: string,
     *     end_time: string,
     *     users: list<string>
     * }>
     */
    public function busySlotsForDate(Carbon $date, array $userIds, ?int $excludeMeetingId = null): array
    {
        $dayStart = $date->copy()->startOfDay();
        $dayEnd = $date->copy()->endOfDay();

        return $this->findScheduleConflicts($dayStart, $dayEnd, $userIds, $excludeMeetingId);
    }

    /**
     * Find non-cancelled meetings overlapping [start, end) for any of the given users.
     * Uses half-open intervals so back-to-back meetings (e.g. 09:00-10:00 and 10:00-11:00) do not conflict.
     *
     * @param  list<int>  $userIds
     * @return list<array{
     *     meeting_id: int,
     *     meeting_number: string|null,
     *     title: string,
     *     starts_at: string,
     *     ends_at: string,
     *     start_time: string,
     *     end_time: string,
     *     users: list<string>
     * }>
     */
    public function findScheduleConflicts(
        Carbon $start,
        ?Carbon $end,
        array $userIds,
        ?int $excludeMeetingId = null,
    ): array {
        $cleanUserIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn (int $id): bool => $id > 0)));

        if ($cleanUserIds === []) {
            return [];
        }

        $effectiveEnd = $end !== null && $end->gt($start)
            ? $end->copy()
            : $start->copy()->addHour();

        $candidates = Meeting::query()
            ->where('status', '!=', 'cancelled')
            ->when($excludeMeetingId !== null, fn ($q) => $q->where('id', '!=', $excludeMeetingId))
            ->where(function ($q) use ($cleanUserIds): void {
                $q->whereIn('organizer_user_id', $cleanUserIds)
                    ->orWhereHas('participants', fn ($p) => $p->whereIn('user_id', $cleanUserIds));
            })
            ->where('starts_at', '<', $effectiveEnd)
            ->where(function ($q) use ($start): void {
                $q->where('ends_at', '>', $start)
                    ->orWhere(function ($open) use ($start): void {
                        $open->whereNull('ends_at')
                            ->where('starts_at', '>', $start->copy()->subHour());
                    });
            })
            ->with(['organizer:id,name', 'participants.user:id,name'])
            ->orderBy('starts_at')
            ->get();

        $conflicts = [];

        foreach ($candidates as $meeting) {
            if ($meeting->starts_at === null) {
                continue;
            }

            $meetingStart = $meeting->starts_at;
            $meetingEnd = $meeting->ends_at !== null && $meeting->ends_at->gt($meetingStart)
                ? $meeting->ends_at
                : $meetingStart->copy()->addHour();

            if (! ($meetingStart->lt($effectiveEnd) && $meetingEnd->gt($start))) {
                continue;
            }

            $matchedUsers = collect();

            if ($meeting->organizer_user_id !== null && in_array((int) $meeting->organizer_user_id, $cleanUserIds, true) && $meeting->organizer !== null) {
                $matchedUsers->push($meeting->organizer->name);
            }

            foreach ($meeting->participants as $participant) {
                if (in_array((int) $participant->user_id, $cleanUserIds, true) && $participant->user !== null) {
                    $matchedUsers->push($participant->user->name);
                }
            }

            $conflicts[] = [
                'meeting_id' => (int) $meeting->id,
                'meeting_number' => $meeting->meeting_number,
                'title' => (string) $meeting->title,
                'starts_at' => $meetingStart->format('Y-m-d\TH:i'),
                'ends_at' => $meetingEnd->format('Y-m-d\TH:i'),
                'start_time' => $meetingStart->format('H:i'),
                'end_time' => $meetingEnd->format('H:i'),
                'users' => $matchedUsers->unique()->values()->all(),
            ];
        }

        return $conflicts;
    }

    /**
     * @param  list<int>  $userIds
     */
    private function assertNoScheduleConflicts(
        Carbon $start,
        ?Carbon $end,
        array $userIds,
        ?int $excludeMeetingId = null,
    ): void {
        $conflicts = $this->findScheduleConflicts($start, $end, $userIds, $excludeMeetingId);

        if ($conflicts === []) {
            return;
        }

        $first = $conflicts[0];
        $who = $first['users'] !== [] ? implode(', ', $first['users']) : 'A participant';
        $extra = count($conflicts) > 1 ? ' (and '.(count($conflicts) - 1).' more conflict'.(count($conflicts) > 2 ? 's' : '').')' : '';

        throw ValidationException::withMessages([
            'starts_at' => "Schedule conflict: {$who} already has \"{$first['title']}\" ({$first['start_time']}–{$first['end_time']}){$extra}.",
        ]);
    }

    /**
     * @param  array<int, mixed>  $participants
     * @return list<int>
     */
    private function collectAttendeeIds(array $participants, int $organizerId): array
    {
        $ids = [$organizerId];

        foreach ($participants as $row) {
            if (is_array($row) && ! empty($row['user_id'])) {
                $ids[] = (int) $row['user_id'];
            }
        }

        return array_values(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)));
    }

    private function notifyAssignedParticipants(Meeting $meeting, User $actor, bool $isUpdate = false): void
    {
        $meeting->loadMissing(['organizer', 'project', 'organizationalUnit']);

        $assignedUserIds = collect($meeting->participants()->pluck('user_id')->all())
            ->push($meeting->organizer_user_id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($assignedUserIds === []) {
            return;
        }

        $recipients = User::query()->whereIn('id', $assignedUserIds)->get();

        if ($isUpdate) {
            $this->notifier->meetingUpdated($meeting, $recipients, $actor);
        } else {
            $this->notifier->meetingAssigned($meeting, $recipients, $actor);
        }
    }
}
