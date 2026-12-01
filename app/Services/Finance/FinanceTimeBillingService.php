<?php

namespace App\Services\Finance;

use App\Models\FinanceBilledTimeEntry;
use App\Models\FinanceInvoice;
use App\Models\FinanceProjectBillingRate;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceTimeBillingService
{
    public function __construct(
        private readonly FinanceInvoiceService $invoices,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Upsert a default or per-user hourly billing rate for a project.
     */
    public function upsertProjectRate(int $projectId, ?int $userId, float $hourlyRate, string $currency, User $actor): FinanceProjectBillingRate
    {
        return FinanceProjectBillingRate::query()->updateOrCreate(
            ['project_id' => $projectId, 'user_id' => $userId],
            [
                'hourly_rate' => round($hourlyRate, 2),
                'currency' => strtoupper(trim($currency)) ?: 'ETB',
                'created_by' => $actor->getKey(),
            ],
        );
    }

    /**
     * Fetch approved, billable, unbilled time entries along with resolved hourly rates.
     *
     * @return array{
     *     entries: list<array{
     *         id: int,
     *         project_id: int,
     *         project_label: string,
     *         user_id: int,
     *         user_name: string,
     *         task_title: ?string,
     *         entry_date: string,
     *         hours: float,
     *         hourly_rate: float,
     *         estimated_amount: float,
     *         description: ?string,
     *     }>,
     *     total_hours: float,
     *     total_amount: float,
     * }
     */
    public function unbilledEntries(?int $projectId = null, ?string $fromDate = null, ?string $toDate = null): array
    {
        $billedIds = FinanceBilledTimeEntry::query()->pluck('time_entry_id');

        $entries = TimeEntry::query()
            ->with(['project:id,project_number,name', 'user:id,name', 'task:id,title'])
            ->where('is_billable', true)
            ->where('hours', '>', 0)
            ->whereNotNull('project_id')
            ->whereHas('timesheet', fn ($q) => $q->where('status', Timesheet::STATUS_APPROVED))
            ->when($billedIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $billedIds))
            ->when($projectId !== null, fn ($q) => $q->where('project_id', $projectId))
            ->when($fromDate !== null && $fromDate !== '', fn ($q) => $q->whereDate('entry_date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn ($q) => $q->whereDate('entry_date', '<=', $toDate))
            ->orderBy('entry_date')
            ->orderBy('id')
            ->limit(500)
            ->get();

        $rates = FinanceProjectBillingRate::query()
            ->when($projectId !== null, fn ($q) => $q->where('project_id', $projectId))
            ->get();

        $rateMap = [];
        foreach ($rates as $r) {
            $key = $r->project_id.':'.($r->user_id ?? 'default');
            $rateMap[$key] = (float) $r->hourly_rate;
        }

        $rows = [];
        $totalHours = 0.0;
        $totalAmount = 0.0;

        foreach ($entries as $entry) {
            $hours = round((float) $entry->hours, 2);
            $rate = $rateMap["{$entry->project_id}:{$entry->user_id}"]
                ?? $rateMap["{$entry->project_id}:default"]
                ?? 0.0;
            $amount = round($hours * $rate, 2);

            $totalHours = round($totalHours + $hours, 2);
            $totalAmount = round($totalAmount + $amount, 2);

            $projectLabel = $entry->project
                ? ($entry->project->project_number ? "{$entry->project->project_number} — {$entry->project->name}" : $entry->project->name)
                : "Project #{$entry->project_id}";

            $rows[] = [
                'id' => $entry->id,
                'project_id' => (int) $entry->project_id,
                'project_label' => $projectLabel,
                'user_id' => (int) $entry->user_id,
                'user_name' => $entry->user?->name ?? 'Unknown',
                'task_title' => $entry->task?->title,
                'entry_date' => (string) $entry->entry_date,
                'hours' => $hours,
                'hourly_rate' => $rate,
                'estimated_amount' => $amount,
                'description' => $entry->description,
            ];
        }

        return [
            'entries' => $rows,
            'total_hours' => $totalHours,
            'total_amount' => $totalAmount,
        ];
    }

    /**
     * Generate a draft customer invoice from selected approved billable time entries.
     *
     * @param  array<string, mixed>  $data
     */
    public function generateInvoiceFromTimeEntries(array $data, User $actor): FinanceInvoice
    {
        $entryIds = array_values(array_unique(array_map('intval', $data['time_entry_ids'] ?? [])));

        if ($entryIds === []) {
            throw ValidationException::withMessages([
                'time_entry_ids' => 'Select at least one approved billable time entry.',
            ]);
        }

        return DB::transaction(function () use ($data, $entryIds, $actor): FinanceInvoice {
            $entries = TimeEntry::query()
                ->with(['timesheet:id,status', 'project:id,project_number,name', 'user:id,name', 'task:id,title'])
                ->whereIn('id', $entryIds)
                ->lockForUpdate()
                ->get();

            if ($entries->count() !== count($entryIds)) {
                throw ValidationException::withMessages([
                    'time_entry_ids' => 'One or more selected time entries could not be found.',
                ]);
            }

            $alreadyBilled = FinanceBilledTimeEntry::query()
                ->whereIn('time_entry_id', $entryIds)
                ->pluck('time_entry_id')
                ->all();

            if ($alreadyBilled !== []) {
                throw ValidationException::withMessages([
                    'time_entry_ids' => 'One or more selected time entries have already been billed on another invoice.',
                ]);
            }

            $projectId = (int) $data['project_id'];
            foreach ($entries as $entry) {
                if (! $entry->is_billable || (float) $entry->hours <= 0) {
                    throw ValidationException::withMessages([
                        'time_entry_ids' => "Time entry #{$entry->id} is not billable.",
                    ]);
                }

                if ((int) $entry->project_id !== $projectId) {
                    throw ValidationException::withMessages([
                        'time_entry_ids' => 'All selected time entries must belong to the selected project.',
                    ]);
                }

                if ($entry->timesheet?->status !== Timesheet::STATUS_APPROVED) {
                    throw ValidationException::withMessages([
                        'time_entry_ids' => "Time entry #{$entry->id} is not on an approved timesheet.",
                    ]);
                }
            }

            $rates = FinanceProjectBillingRate::query()
                ->where('project_id', $projectId)
                ->get();

            $rateMap = [];
            foreach ($rates as $r) {
                $rateMap[$r->user_id ?? 'default'] = (float) $r->hourly_rate;
            }

            $fallbackRate = isset($data['hourly_rate']) && $data['hourly_rate'] !== '' ? round((float) $data['hourly_rate'], 2) : null;
            $taxRateId = ! empty($data['tax_rate_id']) ? (int) $data['tax_rate_id'] : null;
            $groupBy = (string) ($data['group_by'] ?? 'developer');
            $currency = strtoupper(trim((string) ($data['currency'] ?? 'ETB')));

            $resolvedEntries = [];
            foreach ($entries as $entry) {
                $rate = $rateMap[$entry->user_id] ?? $rateMap['default'] ?? $fallbackRate ?? 0.0;
                if ($rate <= 0) {
                    throw ValidationException::withMessages([
                        'hourly_rate' => 'Provide an hourly rate (or configure a project billing rate) greater than zero.',
                    ]);
                }

                $hours = round((float) $entry->hours, 2);
                $resolvedEntries[] = [
                    'entry' => $entry,
                    'hours' => $hours,
                    'rate' => $rate,
                    'amount' => round($hours * $rate, 2),
                ];
            }

            $invoiceItems = [];

            if ($groupBy === 'entry') {
                foreach ($resolvedEntries as $re) {
                    /** @var TimeEntry $e */
                    $e = $re['entry'];
                    $desc = trim(implode(' — ', array_filter([
                        (string) $e->entry_date,
                        $e->user?->name,
                        $e->task?->title ?: $e->description ?: 'Project Engineering',
                    ])));

                    $invoiceItems[] = [
                        'description' => $desc,
                        'quantity' => $re['hours'],
                        'unit_price' => $re['rate'],
                        'tax_rate_id' => $taxRateId,
                    ];
                }
            } elseif ($groupBy === 'summary') {
                $totalHours = round(array_sum(array_column($resolvedEntries, 'hours')), 2);
                $totalAmount = round(array_sum(array_column($resolvedEntries, 'amount')), 2);
                $blendedRate = $totalHours > 0 ? round($totalAmount / $totalHours, 2) : 0.0;
                $projectName = $entries->first()?->project?->name ?? "Project #{$projectId}";

                $invoiceItems[] = [
                    'description' => "Billable Engineering Hours — {$projectName} ({$entries->count()} entries)",
                    'quantity' => $totalHours,
                    'unit_price' => $blendedRate,
                    'tax_rate_id' => $taxRateId,
                ];
            } else {
                // Default: group by developer + rate
                $grouped = [];
                foreach ($resolvedEntries as $re) {
                    /** @var TimeEntry $e */
                    $e = $re['entry'];
                    $key = $e->user_id.':'.$re['rate'];
                    if (! isset($grouped[$key])) {
                        $grouped[$key] = [
                            'user_name' => $e->user?->name ?? 'Engineer',
                            'hours' => 0.0,
                            'rate' => $re['rate'],
                            'count' => 0,
                        ];
                    }
                    $grouped[$key]['hours'] = round($grouped[$key]['hours'] + $re['hours'], 2);
                    $grouped[$key]['count']++;
                }

                $projectName = $entries->first()?->project?->name ?? "Project #{$projectId}";
                foreach ($grouped as $g) {
                    $invoiceItems[] = [
                        'description' => "{$projectName} — {$g['user_name']} ({$g['count']} time ".($g['count'] === 1 ? 'entry' : 'entries').')',
                        'quantity' => $g['hours'],
                        'unit_price' => $g['rate'],
                        'tax_rate_id' => $taxRateId,
                    ];
                }
            }

            $invoice = $this->invoices->createDraft([
                'customer_id' => (int) $data['customer_id'],
                'project_id' => $projectId,
                'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'issue_date' => $data['issue_date'],
                'due_date' => $data['due_date'],
                'currency' => $currency,
                'notes' => $data['notes'] ?? null,
                'items' => $invoiceItems,
            ], $actor);

            foreach ($resolvedEntries as $re) {
                FinanceBilledTimeEntry::query()->create([
                    'time_entry_id' => $re['entry']->id,
                    'invoice_id' => $invoice->id,
                    'billed_hours' => $re['hours'],
                    'hourly_rate' => $re['rate'],
                    'billed_amount' => $re['amount'],
                    'currency' => $currency,
                ]);
            }

            $this->audit->record(
                'finance_invoice.billed_from_timesheets',
                $invoice,
                null,
                [
                    'project_id' => $projectId,
                    'time_entry_count' => count($entryIds),
                    'total_hours' => round(array_sum(array_column($resolvedEntries, 'hours')), 2),
                    'subtotal' => (float) $invoice->subtotal,
                ],
                null,
                $actor,
            );

            return $invoice->fresh(['items', 'customer']);
        });
    }
}
