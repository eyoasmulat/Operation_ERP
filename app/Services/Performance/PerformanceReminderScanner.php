<?php

namespace App\Services\Performance;

use App\Models\PerformanceDevelopmentItem;
use App\Models\PerformanceReview;
use App\Services\Hr\WorkCalendar;

/**
 * Due and overdue reminders for reviews and development actions. The notifier de-duplicates per person, item and day,
 * so running the scanner several times a day never sends the same reminder twice.
 */
final class PerformanceReminderScanner
{
    private const SOON_DAYS = 3;

    public function __construct(
        private readonly PerformanceNotifier $notifier,
        private readonly WorkCalendar $calendar,
    ) {}

    public function run(): int
    {
        $today = $this->calendar->today();
        $soon = now()->parse($today)->addDays(self::SOON_DAYS)->toDateString();
        $count = 0;

        PerformanceReview::query()->with(['employee.user', 'reviewer', 'approver'])->where('status', PerformanceReview::SELF_ASSESSMENT)->whereDate('self_assessment_due', '<=', $soon)
            ->each(function (PerformanceReview $r) use ($today, &$count): void {
                $this->notifier->selfAssessmentDue($r, $r->self_assessment_due->toDateString() < $today ? 'overdue' : 'due soon');
                $count++;
            });

        PerformanceReview::query()->with(['reviewer'])->whereIn('status', [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED])->whereDate('manager_due', '<=', $soon)
            ->each(function (PerformanceReview $r) use ($today, &$count): void {
                $this->notifier->managerAssessmentDue($r, $r->manager_due->toDateString() < $today ? 'overdue' : 'due soon');
                $count++;
            });

        PerformanceReview::query()->with(['approver'])->where('status', PerformanceReview::PENDING_APPROVAL)->whereDate('approval_due', '<', $today)
            ->each(function (PerformanceReview $r) use (&$count): void {
                $this->notifier->approvalOverdue($r);
                $count++;
            });

        PerformanceDevelopmentItem::query()->with('plan.employee.user')->whereIn('status', ['planned', 'in_progress'])->whereDate('target_date', '<=', $soon)
            ->whereHas('plan', fn ($q) => $q->whereIn('status', ['agreed', 'in_progress']))
            ->each(function (PerformanceDevelopmentItem $item) use (&$count): void {
                $this->notifier->developmentDue($item, $item->plan?->employee);
                $count++;
            });

        return $count;
    }
}
