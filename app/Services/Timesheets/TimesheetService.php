<?php

namespace App\Services\Timesheets;

use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TimesheetService
{
    public function __construct(
        private readonly AuditTrail $audit,
    ) {}

    public function getOrCreateForWeek(User $user, Carbon|string $date): Timesheet
    {
        $carbon = is_string($date) ? Carbon::parse($date) : $date->copy();
        $weekStart = $carbon->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
        $weekEnd = $carbon->copy()->endOfWeek(Carbon::SUNDAY)->toDateString();

        return Timesheet::query()->firstOrCreate(
            [
                'user_id' => $user->id,
                'week_start_date' => $weekStart,
            ],
            [
                'organizational_unit_id' => $user->employeeProfile?->organizational_unit_id,
                'week_end_date' => $weekEnd,
                'total_hours' => 0.00,
                'status' => Timesheet::STATUS_DRAFT,
                'created_by' => $user->id,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function logTime(User $user, array $data, User $actor): TimeEntry
    {
        $entryDate = Carbon::parse((string) ($data['entry_date'] ?? now()->toDateString()));
        $timesheet = $this->getOrCreateForWeek($user, $entryDate);

        if (! $timesheet->isEditable()) {
            throw new DomainException("Cannot log time on a {$timesheet->status} timesheet. It must be in draft or rejected status.");
        }

        $hours = round((float) ($data['hours'] ?? 0), 2);
        if ($hours <= 0 || $hours > 24) {
            throw ValidationException::withMessages(['hours' => 'Hours logged must be greater than 0 and at most 24 per entry.']);
        }

        $projectId = ! empty($data['project_id']) ? (int) $data['project_id'] : null;
        $taskId = ! empty($data['task_id']) ? (int) $data['task_id'] : null;

        if ($taskId !== null && $projectId === null) {
            $task = Task::query()->find($taskId);
            $projectId = $task?->project_id;
        }

        return DB::transaction(function () use ($timesheet, $user, $projectId, $taskId, $entryDate, $hours, $data, $actor): TimeEntry {
            $entry = $timesheet->entries()->create([
                'user_id' => $user->id,
                'project_id' => $projectId,
                'task_id' => $taskId,
                'entry_date' => $entryDate->toDateString(),
                'hours' => $hours,
                'description' => $data['description'] ?? null,
                'is_billable' => (bool) ($data['is_billable'] ?? true),
            ]);

            $this->recalculateTotalHours($timesheet);

            $this->audit->record('timesheet.time_logged', $timesheet, null, [
                'entry_id' => $entry->id,
                'hours' => $hours,
                'date' => $entryDate->toDateString(),
            ], null, $actor);

            return $entry;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTimeEntry(TimeEntry $entry, array $data, User $actor): TimeEntry
    {
        $timesheet = $entry->timesheet;
        if (! $timesheet->isEditable()) {
            throw new DomainException("Cannot edit time on a {$timesheet->status} timesheet.");
        }

        $hours = array_key_exists('hours', $data) ? round((float) $data['hours'], 2) : (float) $entry->hours;
        if ($hours <= 0 || $hours > 24) {
            throw ValidationException::withMessages(['hours' => 'Hours logged must be greater than 0 and at most 24 per entry.']);
        }

        return DB::transaction(function () use ($entry, $timesheet, $hours, $data): TimeEntry {
            $entry->update([
                'hours' => $hours,
                'description' => $data['description'] ?? $entry->description,
                'is_billable' => array_key_exists('is_billable', $data) ? (bool) $data['is_billable'] : $entry->is_billable,
                'project_id' => array_key_exists('project_id', $data) ? ($data['project_id'] ?: null) : $entry->project_id,
                'task_id' => array_key_exists('task_id', $data) ? ($data['task_id'] ?: null) : $entry->task_id,
            ]);

            $this->recalculateTotalHours($timesheet);

            return $entry;
        });
    }

    public function deleteTimeEntry(TimeEntry $entry, User $actor): void
    {
        $timesheet = $entry->timesheet;
        if (! $timesheet->isEditable()) {
            throw new DomainException("Cannot delete time entries from a {$timesheet->status} timesheet.");
        }

        DB::transaction(function () use ($entry, $timesheet, $actor): void {
            $before = ['id' => $entry->id, 'hours' => $entry->hours, 'date' => $entry->entry_date?->toDateString()];
            $entry->delete();

            $this->recalculateTotalHours($timesheet);

            $this->audit->record('timesheet.time_deleted', $timesheet, $before, null, null, $actor);
        });
    }

    public function submit(Timesheet $timesheet, User $actor): Timesheet
    {
        if (! $timesheet->isEditable()) {
            throw new DomainException("Timesheet is already {$timesheet->status}.");
        }

        if ($timesheet->entries()->count() === 0) {
            throw ValidationException::withMessages(['entries' => 'Cannot submit an empty timesheet. Please log your hours first.']);
        }

        return DB::transaction(function () use ($timesheet, $actor): Timesheet {
            $this->recalculateTotalHours($timesheet);

            $timesheet->update([
                'status' => Timesheet::STATUS_SUBMITTED,
                'submitted_at' => now(),
                'rejection_reason' => null,
            ]);

            $this->audit->record('timesheet.submitted', $timesheet, null, [
                'total_hours' => $timesheet->total_hours,
            ], null, $actor);

            return $timesheet;
        });
    }

    public function approve(Timesheet $timesheet, User $actor): Timesheet
    {
        if (! $timesheet->isSubmitted()) {
            throw new DomainException("Only submitted timesheets can be approved (currently {$timesheet->status}).");
        }

        if ($timesheet->user_id === $actor->id && ! $actor->can('timesheets.manage_settings') && ! $actor->can('timesheets.view_all')) {
            throw ValidationException::withMessages(['decider' => 'You cannot approve your own timesheet.']);
        }

        return DB::transaction(function () use ($timesheet, $actor): Timesheet {
            $timesheet->update([
                'status' => Timesheet::STATUS_APPROVED,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'rejection_reason' => null,
            ]);

            $this->audit->record('timesheet.approved', $timesheet, null, [
                'total_hours' => $timesheet->total_hours,
                'approved_by' => $actor->name,
            ], null, $actor);

            return $timesheet;
        });
    }

    public function reject(Timesheet $timesheet, string $reason, User $actor): Timesheet
    {
        if (! $timesheet->isSubmitted()) {
            throw new DomainException("Only submitted timesheets can be rejected (currently {$timesheet->status}).");
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A rejection reason is required.']);
        }

        return DB::transaction(function () use ($timesheet, $reason, $actor): Timesheet {
            $timesheet->update([
                'status' => Timesheet::STATUS_REJECTED,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'rejection_reason' => trim($reason),
            ]);

            $this->audit->record('timesheet.rejected', $timesheet, null, [
                'reason' => $reason,
                'rejected_by' => $actor->name,
            ], null, $actor);

            return $timesheet;
        });
    }

    public function recalculateTotalHours(Timesheet $timesheet): void
    {
        $total = (float) $timesheet->entries()->sum('hours');
        $timesheet->update(['total_hours' => $total]);
    }
}
