<?php

namespace App\Services\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\EmployeeProfile;
use App\Models\FollowUpAutomationRun;
use App\Models\User;
use App\Notifications\CrmFollowUpDue;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Sends each open follow-up at most one reminder and one escalation.
 * A row is "claimed" with an atomic UPDATE ... WHERE column IS NULL before notifying,
 * and tracked durably in follow_up_automation_runs for idempotency and audit history.
 */
class FollowUpReminderService
{
    /** @return array{reminded:int, escalated:int, failed:int} */
    public function run(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $result = ['reminded' => 0, 'escalated' => 0, 'failed' => 0];

        $lead = (int) config('crm.reminders.lead_hours', 0);
        $this->open()
            ->whereNull('reminder_sent_at')
            ->where('due_at', '<=', $now->copy()->addHours($lead))
            ->chunkById(100, function ($chunk) use ($now, &$result): void {
                foreach ($chunk as $activity) {
                    $recipient = $activity->assignedTo ?? $activity->owner;
                    $this->process($activity, 'reminder_sent_at', $now, $recipient, false, 'reminded', $result);
                }
            });

        $after = (int) config('crm.reminders.escalate_after_hours', 24);
        $this->open()
            ->whereNull('escalated_at')
            ->where('due_at', '<=', $now->copy()->subHours($after))
            ->chunkById(100, function ($chunk) use ($now, &$result): void {
                foreach ($chunk as $activity) {
                    $recipient = $this->resolveEscalationRecipient($activity);
                    $this->process($activity, 'escalated_at', $now, $recipient, true, 'escalated', $result);
                }
            });

        return $result;
    }

    /**
     * Resolves the escalation recipient in hierarchical order:
     * 1. Assigned employee's direct HR reporting manager (EmployeeProfile.manager -> User)
     * 2. Activity owner if different from assignee
     * 3. CRM manager / supervisor with 'crm_activities.manage' permission
     * 4. Activity owner fallback
     */
    public function resolveEscalationRecipient(Activity $activity): ?User
    {
        $targetUserId = $activity->assigned_to_id ?? $activity->owner_id;

        if ($targetUserId !== null) {
            $employee = EmployeeProfile::query()
                ->where('user_id', $targetUserId)
                ->with(['manager.user'])
                ->first();

            $managerUser = $employee?->manager?->user;
            if ($managerUser !== null && $managerUser->deactivated_at === null) {
                return $managerUser;
            }
        }

        // Fallback: Activity owner if different from the assigned user
        if ($activity->owner_id && (int) $activity->owner_id !== (int) $activity->assigned_to_id && $activity->owner?->deactivated_at === null) {
            return $activity->owner;
        }

        // Fallback: CRM manager/supervisor with crm_activities.manage permission
        $supervisor = User::query()
            ->whereNull('deactivated_at')
            ->when($targetUserId !== null, fn ($q) => $q->where('id', '!=', $targetUserId))
            ->where(function ($q) {
                $q->whereHas('roles.permissions', fn ($p) => $p->where('name', 'crm_activities.manage'))
                    ->orWhereHas('permissionGrants', fn ($g) => $g->where('effect', 'allow')->whereNull('revoked_at')->whereNull('expires_at')->whereHas('permission', fn ($p) => $p->where('name', 'crm_activities.manage')));
            })
            ->first();

        if ($supervisor !== null) {
            return $supervisor;
        }

        return $activity->owner;
    }

    /** @return Builder<Activity> */
    private function open(): Builder
    {
        return Activity::query()
            ->with(['assignedTo', 'owner'])
            ->where('type', ActivityType::FollowUp)
            ->where('status', ActivityStatus::Open)
            ->whereNotNull('due_at');
    }

    /** @param array{reminded:int, escalated:int, failed:int} $result */
    private function process(Activity $activity, string $column, CarbonInterface $now, ?User $recipient, bool $escalation, string $counter, array &$result): void
    {
        $runType = $escalation ? 'escalation' : 'reminder';
        $idempotencyKey = "activity_{$activity->id}_{$runType}";

        // Check if already completed in idempotency ledger
        $alreadyCompleted = FollowUpAutomationRun::query()
            ->where('idempotency_key', $idempotencyKey)
            ->where('status', 'completed')
            ->exists();

        if ($alreadyCompleted) {
            return;
        }

        $claimed = Activity::query()->whereKey($activity->id)->whereNull($column)->update([$column => $now]) === 1;

        if (! $claimed) {
            return;
        }

        /** @var FollowUpAutomationRun $run */
        $run = FollowUpAutomationRun::query()->updateOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'activity_id' => $activity->id,
                'run_type' => $runType,
                'recipient_user_id' => $recipient?->id,
                'status' => 'pending',
                'attempted_at' => $now,
                'error_message' => null,
            ]
        );

        if ($recipient === null) {
            $run->update([
                'status' => 'completed',
                'completed_at' => $now,
                'error_message' => 'No eligible recipient available',
            ]);

            return;
        }

        try {
            $recipient->notify(new CrmFollowUpDue($activity, $escalation));
            $run->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);
            $result[$counter]++;
        } catch (Throwable $e) {
            // Release the claim so the next run retries, and record error in ledger
            Activity::query()->whereKey($activity->id)->update([$column => null]);
            $run->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            report($e);
            $result['failed']++;
        }
    }
}
