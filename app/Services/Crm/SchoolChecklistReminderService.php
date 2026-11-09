<?php

namespace App\Services\Crm;

use App\Models\CrmSchoolChecklistItem;
use App\Models\User;
use App\Notifications\CrmChecklistItemDue;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Notifies the responsible person once for each school checklist item that has
 * entered its reminder window (due_date - remind_days_before <= today).
 * A row is "claimed" with an atomic UPDATE ... WHERE reminded_at IS NULL before
 * notifying; the claim is released on failure so the next run retries.
 */
class SchoolChecklistReminderService
{
    /** @return array{reminded:int, skipped:int, failed:int} */
    public function run(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $today = $now->copy()->startOfDay();
        $result = ['reminded' => 0, 'skipped' => 0, 'failed' => 0];

        CrmSchoolChecklistItem::query()
            ->with(['school', 'task'])
            ->whereNull('reminded_at')
            ->whereNotNull('due_date')
            ->whereNotIn('status', ['completed', 'skipped'])
            ->chunkById(100, function ($items) use ($today, $now, &$result): void {
                foreach ($items as $item) {
                    $windowStarts = $item->due_date->copy()->subDays($item->remind_days_before);

                    if ($windowStarts->gt($today)) {
                        continue;
                    }

                    $recipient = $this->resolveRecipient($item);

                    if ($recipient === null) {
                        $result['skipped']++;

                        continue;
                    }

                    $claimed = CrmSchoolChecklistItem::query()
                        ->whereKey($item->id)
                        ->whereNull('reminded_at')
                        ->update(['reminded_at' => $now]) === 1;

                    if (! $claimed) {
                        continue;
                    }

                    try {
                        $recipient->notify(new CrmChecklistItemDue($item));
                        $result['reminded']++;
                    } catch (Throwable $e) {
                        CrmSchoolChecklistItem::query()->whereKey($item->id)->update(['reminded_at' => null]);
                        report($e);
                        $result['failed']++;
                    }
                }
            });

        return $result;
    }

    /**
     * First active user in responsibility order: item assignee, linked task
     * assignee, school implementation owner, school sales owner.
     */
    private function resolveRecipient(CrmSchoolChecklistItem $item): ?User
    {
        $candidateIds = array_values(array_unique(array_filter([
            $item->assigned_to_user_id,
            $item->task?->assignee_user_id,
            $item->school?->implementation_owner_id,
            $item->school?->sales_owner_id,
        ])));

        if ($candidateIds === []) {
            return null;
        }

        $users = User::query()
            ->whereNull('deactivated_at')
            ->whereIn('id', $candidateIds)
            ->get()
            ->keyBy('id');

        foreach ($candidateIds as $userId) {
            if ($users->has($userId)) {
                return $users->get($userId);
            }
        }

        return null;
    }
}
