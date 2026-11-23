<?php

namespace App\Services\Finance;

use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceJournalEntry;
use App\Models\FinanceJournalLine;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceJournalService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Post a balanced double-entry journal entry.
     *
     * @param  list<array{
     *     account_id: int,
     *     cost_center_id?: int|null,
     *     description?: string|null,
     *     debit?: float|int|string,
     *     credit?: float|int|string
     * }>  $lines
     */
    public function post(
        CarbonInterface|string $entryDate,
        string $description,
        array $lines,
        ?User $actor = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        string $currency = 'ETB',
    ): FinanceJournalEntry {
        $date = $entryDate instanceof CarbonInterface ? $entryDate : Carbon::parse($entryDate);
        $period = $this->resolveOpenFiscalPeriod($date);

        $normalized = [];
        $totalDebitCents = 0;
        $totalCreditCents = 0;

        foreach ($lines as $line) {
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);

            if ($debit <= 0 && $credit <= 0) {
                continue;
            }

            if ($debit > 0 && $credit > 0) {
                throw ValidationException::withMessages([
                    'journal' => 'A journal line cannot have both a debit and a credit amount.',
                ]);
            }

            $totalDebitCents += (int) round($debit * 100);
            $totalCreditCents += (int) round($credit * 100);

            $normalized[] = [
                'account_id' => (int) $line['account_id'],
                'cost_center_id' => isset($line['cost_center_id']) ? (int) $line['cost_center_id'] : null,
                'description' => $line['description'] ?? null,
                'debit' => $debit,
                'credit' => $credit,
            ];
        }

        if ($normalized === [] || $totalDebitCents <= 0) {
            throw ValidationException::withMessages([
                'journal' => 'A journal entry must contain at least one positive debit and credit line.',
            ]);
        }

        if ($totalDebitCents !== $totalCreditCents) {
            throw ValidationException::withMessages([
                'journal' => 'Journal entry is out of balance: total debits must equal total credits.',
            ]);
        }

        return DB::transaction(function () use ($date, $period, $referenceType, $referenceId, $description, $currency, $totalDebitCents, $totalCreditCents, $actor, $normalized): FinanceJournalEntry {
            $entry = FinanceJournalEntry::query()->create([
                'entry_number' => $this->ids->next('finance_journal'),
                'entry_date' => $date->toDateString(),
                'fiscal_period_id' => $period?->id,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
                'currency' => strtoupper($currency),
                'total_debit' => round($totalDebitCents / 100, 2),
                'total_credit' => round($totalCreditCents / 100, 2),
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => $actor?->getKey(),
            ]);

            foreach ($normalized as $line) {
                FinanceJournalLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    ...$line,
                ]);
            }

            $this->audit->record(
                'finance_journal_entry.posted',
                $entry,
                null,
                [
                    'entry_number' => $entry->entry_number,
                    'entry_date' => $entry->entry_date?->toDateString(),
                    'reference_type' => $entry->reference_type,
                    'reference_id' => $entry->reference_id,
                    'total_debit' => (float) $entry->total_debit,
                    'total_credit' => (float) $entry->total_credit,
                    'lines' => $normalized,
                ],
                null,
                $actor,
            );

            return $entry->load('lines.account');
        });
    }

    public function reverse(
        FinanceJournalEntry $original,
        CarbonInterface|string $entryDate,
        string $description,
        ?User $actor = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): FinanceJournalEntry {
        $original->loadMissing('lines');

        $reversedLines = $original->lines->map(fn (FinanceJournalLine $line): array => [
            'account_id' => (int) $line->account_id,
            'cost_center_id' => $line->cost_center_id ? (int) $line->cost_center_id : null,
            'description' => $line->description,
            'debit' => (float) $line->credit,
            'credit' => (float) $line->debit,
        ])->all();

        $reversal = $this->post(
            entryDate: $entryDate,
            description: $description,
            lines: $reversedLines,
            actor: $actor,
            referenceType: $referenceType,
            referenceId: $referenceId,
            currency: $original->currency,
        );

        $this->audit->record(
            'finance_journal_entry.reversed',
            $original,
            ['entry_number' => $original->entry_number],
            ['reversal_entry_id' => $reversal->id, 'reversal_entry_number' => $reversal->entry_number],
            null,
            $actor,
        );

        return $reversal;
    }

    private function resolveOpenFiscalPeriod(CarbonInterface $date): ?FinanceFiscalPeriod
    {
        $dateString = $date->toDateString();

        $closed = FinanceFiscalPeriod::query()
            ->where('starts_on', '<=', $dateString)
            ->where('ends_on', '>=', $dateString)
            ->where('status', FiscalPeriodStatus::Closed->value)
            ->first();

        if ($closed !== null) {
            throw ValidationException::withMessages([
                'date' => "Cannot post transaction on {$dateString}: fiscal period \"{$closed->name}\" is closed.",
            ]);
        }

        return FinanceFiscalPeriod::query()
            ->where('starts_on', '<=', $dateString)
            ->where('ends_on', '>=', $dateString)
            ->where('status', FiscalPeriodStatus::Open->value)
            ->first();
    }
}
