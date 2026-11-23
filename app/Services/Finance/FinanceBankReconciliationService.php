<?php

namespace App\Services\Finance;

use App\Enums\Finance\AccountType;
use App\Models\FinanceAccount;
use App\Models\FinanceBankAccount;
use App\Models\FinanceBankReconciliation;
use App\Models\FinanceBankReconciliationLine;
use App\Models\FinanceJournalLine;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceBankReconciliationService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createBankAccount(array $data, User $actor): FinanceBankAccount
    {
        $glAccount = $this->validateCashAssetAccount((int) $data['gl_account_id']);

        return FinanceBankAccount::query()->create([
            'account_code' => strtoupper(trim((string) $data['account_code'])),
            'name' => trim((string) $data['name']),
            'bank_name' => trim((string) $data['bank_name']),
            'account_number' => isset($data['account_number']) ? trim((string) $data['account_number']) ?: null : null,
            'branch' => isset($data['branch']) ? trim((string) $data['branch']) ?: null : null,
            'gl_account_id' => $glAccount->id,
            'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
            'opening_balance' => round((float) ($data['opening_balance'] ?? 0), 2),
            'is_active' => true,
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
            'created_by' => $actor->getKey(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBankAccount(FinanceBankAccount $bankAccount, array $data): FinanceBankAccount
    {
        $glAccount = $this->validateCashAssetAccount((int) $data['gl_account_id'], $bankAccount->id);
        $newOpeningBalance = round((float) ($data['opening_balance'] ?? $bankAccount->opening_balance), 2);

        $hasCompletedReconciliation = $bankAccount->reconciliations()
            ->where('status', FinanceBankReconciliation::STATUS_COMPLETED)
            ->exists();

        if ($hasCompletedReconciliation) {
            if (abs($newOpeningBalance - (float) $bankAccount->opening_balance) >= 0.01) {
                throw ValidationException::withMessages([
                    'opening_balance' => 'Opening balance is locked once a reconciliation has been completed. Post an adjusting journal entry instead.',
                ]);
            }

            if ((int) $glAccount->id !== (int) $bankAccount->gl_account_id) {
                throw ValidationException::withMessages([
                    'gl_account_id' => 'The linked GL account cannot be changed after a reconciliation has been completed.',
                ]);
            }
        }

        $bankAccount->update([
            'account_code' => strtoupper(trim((string) $data['account_code'])),
            'name' => trim((string) $data['name']),
            'bank_name' => trim((string) $data['bank_name']),
            'account_number' => isset($data['account_number']) ? trim((string) $data['account_number']) ?: null : null,
            'branch' => isset($data['branch']) ? trim((string) $data['branch']) ?: null : null,
            'gl_account_id' => $glAccount->id,
            'currency' => strtoupper(trim((string) ($data['currency'] ?? $bankAccount->currency ?? 'ETB'))),
            'opening_balance' => $newOpeningBalance,
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
        ]);

        return $bankAccount->fresh();
    }

    public function setBankAccountActive(FinanceBankAccount $bankAccount, bool $active): FinanceBankAccount
    {
        if ($active) {
            $this->validateCashAssetAccount((int) $bankAccount->gl_account_id, $bankAccount->id);
        }

        $bankAccount->update(['is_active' => $active]);

        return $bankAccount->fresh();
    }

    /**
     * Compute the current GL book balance for a bank account up to an optional cutoff date.
     */
    public function bookBalance(FinanceBankAccount $bankAccount, ?string $asOfDate = null): float
    {
        $netMovement = (float) FinanceJournalLine::query()
            ->join('finance_journal_entries', 'finance_journal_entries.id', '=', 'finance_journal_lines.journal_entry_id')
            ->where('finance_journal_entries.status', 'posted')
            ->where('finance_journal_lines.account_id', $bankAccount->gl_account_id)
            ->when($asOfDate !== null && $asOfDate !== '', fn ($q) => $q->whereDate('finance_journal_entries.entry_date', '<=', $asOfDate))
            ->selectRaw('COALESCE(SUM(finance_journal_lines.debit - finance_journal_lines.credit), 0) as net')
            ->value('net');

        return round((float) $bankAccount->opening_balance + $netMovement, 2);
    }

    /**
     * Compute the baseline cleared balance from opening_balance + completed reconciliations prior to an optional reconciliation ID.
     */
    public function priorClearedBalance(FinanceBankAccount $bankAccount, ?int $beforeReconciliationId = null): float
    {
        $priorCleared = (float) FinanceBankReconciliationLine::query()
            ->join('finance_bank_reconciliations', 'finance_bank_reconciliations.id', '=', 'finance_bank_reconciliation_lines.reconciliation_id')
            ->where('finance_bank_reconciliations.bank_account_id', $bankAccount->id)
            ->where('finance_bank_reconciliations.status', FinanceBankReconciliation::STATUS_COMPLETED)
            ->when($beforeReconciliationId !== null, fn ($q) => $q->where('finance_bank_reconciliations.id', '<', $beforeReconciliationId))
            ->sum('finance_bank_reconciliation_lines.cleared_amount');

        return round((float) $bankAccount->opening_balance + $priorCleared, 2);
    }

    /**
     * Start a new statement reconciliation session for a bank account.
     *
     * @param  array<string, mixed>  $data
     */
    public function startReconciliation(FinanceBankAccount $bankAccount, array $data, User $actor): FinanceBankReconciliation
    {
        return DB::transaction(function () use ($bankAccount, $data, $actor): FinanceBankReconciliation {
            $statementDate = (string) $data['statement_date'];
            $statementEnding = round((float) $data['statement_ending_balance'], 2);
            $bookBalance = $this->bookBalance($bankAccount, $statementDate);
            $clearedBalance = $this->priorClearedBalance($bankAccount);
            $difference = round($statementEnding - $clearedBalance, 2);

            $rec = FinanceBankReconciliation::query()->create([
                'reconciliation_number' => $this->ids->next('finance_reconciliation'),
                'bank_account_id' => $bankAccount->id,
                'statement_date' => $statementDate,
                'statement_ending_balance' => $statementEnding,
                'book_balance' => $bookBalance,
                'cleared_balance' => $clearedBalance,
                'difference' => $difference,
                'status' => FinanceBankReconciliation::STATUS_IN_PROGRESS,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'created_by' => $actor->getKey(),
            ]);

            $this->audit->record(
                'finance_bank_reconciliation.started',
                $rec,
                null,
                [
                    'bank_account_id' => $bankAccount->id,
                    'statement_date' => $statementDate,
                    'statement_ending_balance' => $statementEnding,
                    'book_balance' => $bookBalance,
                ],
                null,
                $actor,
            );

            return $rec;
        });
    }

    /**
     * Save cleared journal lines on an in-progress reconciliation and optionally complete it.
     *
     * @param  list<int>  $journalLineIds
     */
    public function syncAndOptionallyComplete(
        FinanceBankReconciliation $reconciliation,
        array $journalLineIds,
        bool $complete,
        ?string $notes,
        User $actor,
    ): FinanceBankReconciliation {
        return DB::transaction(function () use ($reconciliation, $journalLineIds, $complete, $notes, $actor): FinanceBankReconciliation {
            $locked = FinanceBankReconciliation::query()
                ->lockForUpdate()
                ->with('bankAccount')
                ->findOrFail($reconciliation->id);

            if ($locked->isCompleted()) {
                throw ValidationException::withMessages([
                    'reconciliation' => 'Completed reconciliations cannot be modified.',
                ]);
            }

            $bankAccount = $locked->bankAccount;
            $cleanIds = array_values(array_unique(array_map('intval', $journalLineIds)));

            // Validate selected journal lines belong to this bank's GL account, are posted <= statement_date, and aren't cleared elsewhere.
            $validLines = $cleanIds === []
                ? collect()
                : FinanceJournalLine::query()
                    ->with('journalEntry:id,status,entry_date')
                    ->whereIn('id', $cleanIds)
                    ->where('account_id', $bankAccount->gl_account_id)
                    ->whereHas('journalEntry', fn ($q) => $q
                        ->where('status', 'posted')
                        ->whereDate('entry_date', '<=', $locked->statement_date->toDateString()))
                    ->get();

            if ($validLines->count() !== count($cleanIds)) {
                throw ValidationException::withMessages([
                    'journal_line_ids' => 'One or more selected ledger lines are invalid for this bank account or statement date.',
                ]);
            }

            $clearedElsewhere = FinanceBankReconciliationLine::query()
                ->whereIn('journal_line_id', $cleanIds)
                ->where('reconciliation_id', '!=', $locked->id)
                ->exists();

            if ($clearedElsewhere) {
                throw ValidationException::withMessages([
                    'journal_line_ids' => 'One or more selected lines are already cleared in another reconciliation.',
                ]);
            }

            $locked->lines()->delete();

            $sessionClearedSum = 0.0;
            foreach ($validLines as $line) {
                $signedAmount = round((float) $line->debit - (float) $line->credit, 2);
                $sessionClearedSum = round($sessionClearedSum + $signedAmount, 2);

                FinanceBankReconciliationLine::query()->create([
                    'reconciliation_id' => $locked->id,
                    'journal_line_id' => $line->id,
                    'cleared_amount' => $signedAmount,
                ]);
            }

            $priorCleared = $this->priorClearedBalance($bankAccount, $locked->id);
            $newClearedBalance = round($priorCleared + $sessionClearedSum, 2);
            $difference = round((float) $locked->statement_ending_balance - $newClearedBalance, 2);
            $bookBalance = $this->bookBalance($bankAccount, $locked->statement_date->toDateString());

            if ($complete && abs($difference) >= 0.01) {
                throw ValidationException::withMessages([
                    'reconciliation' => "Cannot complete reconciliation: difference must be 0.00 (currently {$difference}).",
                ]);
            }

            $locked->update([
                'book_balance' => $bookBalance,
                'cleared_balance' => $newClearedBalance,
                'difference' => $difference,
                'notes' => $notes !== null ? (trim($notes) ?: null) : $locked->notes,
                'status' => $complete ? FinanceBankReconciliation::STATUS_COMPLETED : FinanceBankReconciliation::STATUS_IN_PROGRESS,
                'completed_at' => $complete ? now() : null,
                'completed_by' => $complete ? $actor->getKey() : null,
            ]);

            if ($complete) {
                $this->audit->record(
                    'finance_bank_reconciliation.completed',
                    $locked,
                    ['status' => FinanceBankReconciliation::STATUS_IN_PROGRESS],
                    [
                        'status' => FinanceBankReconciliation::STATUS_COMPLETED,
                        'cleared_balance' => $newClearedBalance,
                        'cleared_line_count' => count($cleanIds),
                    ],
                    null,
                    $actor,
                );
            }

            return $locked->fresh(['bankAccount', 'lines']);
        });
    }

    /**
     * Cancel and delete an in-progress reconciliation (releasing any temporarily checked lines).
     */
    public function cancelReconciliation(FinanceBankReconciliation $reconciliation, User $actor): void
    {
        DB::transaction(function () use ($reconciliation): void {
            $locked = FinanceBankReconciliation::query()->lockForUpdate()->findOrFail($reconciliation->id);

            if ($locked->isCompleted()) {
                throw ValidationException::withMessages([
                    'reconciliation' => 'Completed reconciliations cannot be cancelled or deleted.',
                ]);
            }

            $locked->delete();
        });
    }

    private function validateCashAssetAccount(int $accountId, ?int $ignoreBankAccountId = null): FinanceAccount
    {
        $account = FinanceAccount::query()->findOrFail($accountId);

        if ($account->type !== AccountType::Asset || in_array($account->code, ['1100', '1150', '1160'], true)) {
            throw ValidationException::withMessages([
                'gl_account_id' => 'Bank accounts must be linked to a Cash/Bank Asset GL account (not a Receivable account).',
            ]);
        }

        $alreadyLinked = FinanceBankAccount::query()
            ->where('gl_account_id', $account->id)
            ->where('is_active', true)
            ->when($ignoreBankAccountId !== null, fn ($q) => $q->where('id', '!=', $ignoreBankAccountId))
            ->first();

        if ($alreadyLinked !== null) {
            throw ValidationException::withMessages([
                'gl_account_id' => "GL account {$account->code} — {$account->name} is already linked to active bank account \"{$alreadyLinked->name}\" ({$alreadyLinked->account_code}). Create a separate Cash/Bank sub-account in Chart of Accounts first.",
            ]);
        }

        return $account;
    }
}
