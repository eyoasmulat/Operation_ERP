<?php

namespace App\Services\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Models\Activity;
use App\Notifications\CrmFollowUpDue;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Sends each open follow-up at most one reminder and one escalation.
 * A row is "claimed" with an atomic UPDATE ... WHERE column IS NULL before notifying,
 * so overlapping scheduler runs or retries can never produce duplicates.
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
                    $this->process($activity, 'reminder_sent_at', $now, $activity->assignedTo ?? $activity->owner, false, 'reminded', $result);
                }
            });

        $after = (int) config('crm.reminders.escalate_after_hours', 24);
        $this->open()
            ->whereNull('escalated_at')
            ->where('due_at', '<=', $now->copy()->subHours($after))
            ->chunkById(100, function ($chunk) use ($now, &$result): void {
                foreach ($chunk as $activity) {
                    // Escalate to the owner. If the owner is already the assignee there is nobody above them
                    // to tell, so the row is only marked to avoid rescanning it.
                    $recipient = (int) $activity->owner_id !== (int) $activity->assigned_to_id ? $activity->owner : null;
                    $this->process($activity, 'escalated_at', $now, $recipient, true, 'escalated', $result);
                }
            });

        return $result;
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
    private function process(Activity $activity, string $column, CarbonInterface $now, mixed $recipient, bool $escalation, string $counter, array &$result): void
    {
        $claimed = Activity::query()->whereKey($activity->id)->whereNull($column)->update([$column => $now]) === 1;

        if (! $claimed || $recipient === null) {
            return;
        }

        try {
            $recipient->notify(new CrmFollowUpDue($activity, $escalation));
            $result[$counter]++;
        } catch (Throwable $e) {
            // Release the claim so the next run retries, and surface the failure.
            Activity::query()->whereKey($activity->id)->update([$column => null]);
            report($e);
            $result['failed']++;
        }
    }
}
