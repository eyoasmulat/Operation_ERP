<?php

namespace App\Services\Finance;

use App\Enums\CustomerPartyType;
use App\Enums\CustomerStatus;
use App\Enums\Finance\AccountType;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceImportBatch;
use App\Models\FinanceTaxRate;
use App\Models\FinanceVendor;
use App\Models\Organization;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class FinanceLegacyImportService
{
    public const TYPE_OPENING_BALANCES = 'opening_balances';

    public const TYPE_ACCOUNTS = 'accounts';

    public const TYPE_VENDORS = 'vendors';

    public const TYPE_INVOICES = 'invoices';

    public const TYPE_BILLS = 'bills';

    public const TYPE_JOURNALS = 'journals';

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly FinanceTableExportService $exporter,
        private readonly FinanceJournalService $journals,
        private readonly FinanceInvoiceService $invoices,
        private readonly FinanceBillService $bills,
        private readonly IdSequenceService $ids,
        private readonly AuditTrail $audit,
        private readonly FinanceSystemAccounts $accounts,
    ) {}

    /**
     * @return list<array{
     *     value: string,
     *     label: string,
     *     description: string,
     *     headers: list<string>
     * }>
     */
    public function supportedTypes(): array
    {
        return [
            [
                'value' => self::TYPE_OPENING_BALANCES,
                'label' => 'Opening Trial Balance (GL Cutover)',
                'description' => 'Bring over starting General Ledger account balances as of your cutover date. Any net debit/credit difference is automatically plugged to Owner Equity (3000) and shown in the dry-run preview.',
                'headers' => ['cutover_date', 'account_code', 'debit', 'credit', 'description'],
            ],
            [
                'value' => self::TYPE_ACCOUNTS,
                'label' => 'Chart of Accounts',
                'description' => 'Bulk import or update custom Asset, Liability, Equity, Revenue, and Expense GL accounts (including Cash & Bank flag).',
                'headers' => ['code', 'name', 'type', 'normal_balance', 'is_cash_account', 'description'],
            ],
            [
                'value' => self::TYPE_VENDORS,
                'label' => 'Vendors / Suppliers (AP)',
                'description' => 'Import supplier master records with TIN, payment terms, and default expense GL account.',
                'headers' => ['name', 'tax_id', 'email', 'phone', 'payment_terms_days', 'currency', 'default_expense_account_code', 'address', 'notes'],
            ],
            [
                'value' => self::TYPE_INVOICES,
                'label' => 'Customer Invoices (Open AR)',
                'description' => 'Import unpaid or historical customer invoices, automatically resolving organizational customers and posting AR & VAT ledger entries.',
                'headers' => ['legacy_invoice_ref', 'customer_name', 'customer_tin', 'customer_email', 'issue_date', 'due_date', 'description', 'quantity', 'unit_price', 'tax_code', 'revenue_account_code', 'currency'],
            ],
            [
                'value' => self::TYPE_BILLS,
                'label' => 'Vendor Bills (Open AP)',
                'description' => 'Import unpaid supplier bills, automatically resolving vendors and posting AP & Input VAT ledger entries.',
                'headers' => ['vendor_reference', 'vendor_name', 'vendor_tin', 'bill_date', 'due_date', 'description', 'quantity', 'unit_price', 'tax_code', 'expense_account_code', 'currency'],
            ],
            [
                'value' => self::TYPE_JOURNALS,
                'label' => 'Historical GL Journal Entries',
                'description' => 'Import multi-line balanced double-entry journals grouped by entry_group.',
                'headers' => ['entry_group', 'entry_date', 'entry_description', 'account_code', 'debit', 'credit', 'line_description', 'cost_center_code'],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function validTypeKeys(): array
    {
        return array_column($this->supportedTypes(), 'value');
    }

    /**
     * Update legacy prior-year turnover and final CIT/MAT baseline on a Fiscal Year.
     */
    public function updateFiscalYearBaseline(
        FinanceFiscalYear $fiscalYear,
        ?float $legacyGrossTurnover,
        ?float $legacyFinalTaxAmount,
        User $actor,
    ): FinanceFiscalYear {
        return DB::transaction(function () use ($fiscalYear, $legacyGrossTurnover, $legacyFinalTaxAmount, $actor): FinanceFiscalYear {
            $locked = FinanceFiscalYear::query()->lockForUpdate()->findOrFail($fiscalYear->id);

            $before = [
                'legacy_gross_turnover' => $locked->legacy_gross_turnover !== null ? (float) $locked->legacy_gross_turnover : null,
                'legacy_final_tax_amount' => $locked->legacy_final_tax_amount !== null ? (float) $locked->legacy_final_tax_amount : null,
            ];

            $locked->update([
                'legacy_gross_turnover' => $legacyGrossTurnover !== null ? round(max(0, $legacyGrossTurnover), 2) : null,
                'legacy_final_tax_amount' => $legacyFinalTaxAmount !== null ? round(max(0, $legacyFinalTaxAmount), 2) : null,
            ]);

            $this->audit->record(
                'finance_fiscal_year.updated',
                $locked,
                $before,
                [
                    'legacy_gross_turnover' => $locked->legacy_gross_turnover !== null ? (float) $locked->legacy_gross_turnover : null,
                    'legacy_final_tax_amount' => $locked->legacy_final_tax_amount !== null ? (float) $locked->legacy_final_tax_amount : null,
                    'source' => 'legacy_tax_baseline',
                ],
                null,
                $actor,
            );

            return $locked->fresh();
        });
    }

    /**
     * Stream a downloadable CSV or XLSX template with sample rows for the given import type.
     */
    public function downloadTemplate(string $type, string $format = 'csv'): StreamedResponse
    {
        $definition = collect($this->supportedTypes())->firstWhere('value', $type);
        if ($definition === null) {
            throw ValidationException::withMessages([
                'import_type' => 'Unsupported import template type.',
            ]);
        }

        $sampleRows = $this->sampleRowsFor($type);
        $models = collect($sampleRows)->map(static function (array $cells): Model {
            $model = new class extends Model {};
            $model->forceFill(['cells' => $cells]);

            return $model;
        });

        return $this->exporter->stream(
            query: $models,
            format: $format,
            filenamePrefix: "finance-template-{$type}",
            sheetTitle: substr(preg_replace('/[^A-Za-z0-9 ]/', '', $definition['label']) ?: 'Template', 0, 31),
            headers: $definition['headers'],
            rowMapper: static fn (Model $m): array => (array) $m->getAttribute('cells'),
        );
    }

    /**
     * Parse an uploaded CSV/XLSX file, run dry-run validation, and store a preview batch.
     */
    public function previewUpload(string $type, UploadedFile $file, User $actor): FinanceImportBatch
    {
        if (! in_array($type, $this->validTypeKeys(), true)) {
            throw ValidationException::withMessages([
                'import_type' => 'Unsupported import dataset type.',
            ]);
        }

        $rawRows = $this->reader->readUploadedFile($file);

        [$normalizedRows, $errors, $summary] = match ($type) {
            self::TYPE_OPENING_BALANCES => $this->validateOpeningBalances($rawRows),
            self::TYPE_ACCOUNTS => $this->validateAccounts($rawRows),
            self::TYPE_VENDORS => $this->validateVendors($rawRows),
            self::TYPE_INVOICES => $this->validateInvoices($rawRows),
            self::TYPE_BILLS => $this->validateBills($rawRows),
            self::TYPE_JOURNALS => $this->validateJournals($rawRows),
        };

        $errorRowNumbers = collect($errors)->pluck('row')->unique()->count();
        $totalRows = count($rawRows);
        $validRows = max(0, $totalRows - $errorRowNumbers);

        return DB::transaction(function () use ($type, $file, $totalRows, $validRows, $errorRowNumbers, $normalizedRows, $errors, $summary, $actor): FinanceImportBatch {
            return FinanceImportBatch::query()->create([
                'batch_number' => $this->ids->next('finance_import_batch'),
                'import_type' => $type,
                'original_filename' => $file->getClientOriginalName() ?: "{$type}.csv",
                'total_rows' => $totalRows,
                'valid_rows' => $validRows,
                'error_rows' => count($errors),
                'status' => 'previewed',
                'payload_json' => [
                    'rows' => $normalizedRows,
                    'errors' => $errors,
                    'error_row_count' => $errorRowNumbers,
                    'summary' => $summary,
                ],
                'created_by' => $actor->getKey(),
            ]);
        });
    }

    /**
     * Commit a validated preview batch atomically inside a DB transaction.
     */
    public function commitBatch(FinanceImportBatch $batch, User $actor): FinanceImportBatch
    {
        return DB::transaction(function () use ($batch, $actor): FinanceImportBatch {
            $locked = FinanceImportBatch::query()->lockForUpdate()->findOrFail($batch->id);

            if ($locked->status === 'committed') {
                throw ValidationException::withMessages([
                    'batch' => "Batch {$locked->batch_number} has already been committed.",
                ]);
            }

            if ($locked->status !== 'previewed') {
                throw ValidationException::withMessages([
                    'batch' => "Batch {$locked->batch_number} cannot be committed in status '{$locked->status}'.",
                ]);
            }

            if ($locked->error_rows > 0) {
                throw ValidationException::withMessages([
                    'batch' => "Batch {$locked->batch_number} contains {$locked->error_rows} validation error(s). Please fix the file and re-upload.",
                ]);
            }

            $payload = (array) ($locked->payload_json ?? []);
            /** @var list<array<string, mixed>> $rows */
            $rows = array_values((array) ($payload['rows'] ?? []));

            if ($rows === []) {
                throw ValidationException::withMessages([
                    'batch' => 'This import batch has no validated rows to commit.',
                ]);
            }

            $commitResult = match ($locked->import_type) {
                self::TYPE_OPENING_BALANCES => $this->commitOpeningBalances($rows, $locked, $actor),
                self::TYPE_ACCOUNTS => $this->commitAccounts($rows, $actor),
                self::TYPE_VENDORS => $this->commitVendors($rows, $actor),
                self::TYPE_INVOICES => $this->commitInvoices($rows, $actor),
                self::TYPE_BILLS => $this->commitBills($rows, $actor),
                self::TYPE_JOURNALS => $this->commitJournals($rows, $locked, $actor),
                default => throw ValidationException::withMessages([
                    'batch' => "Unsupported import type '{$locked->import_type}'.",
                ]),
            };

            $payload['commit_result'] = $commitResult;

            $locked->update([
                'status' => 'committed',
                'committed_at' => now(),
                'payload_json' => $payload,
            ]);

            $this->audit->record(
                'finance_import_batch.committed',
                $locked,
                null,
                [
                    'batch_number' => $locked->batch_number,
                    'import_type' => $locked->import_type,
                    'total_rows' => $locked->total_rows,
                    'commit_result' => $commitResult,
                ],
                null,
                $actor,
            );

            return $locked->fresh();
        });
    }

    /**
     * @param  list<array<string, string>>  $rawRows
     * @return array{0: list<array<string, mixed>>, 1: list<array{row: int, field: string, message: string}>, 2: array<string, mixed>}
     */
    private function validateOpeningBalances(array $rawRows): array
    {
        $accountsByCode = FinanceAccount::query()->active()->get()->keyBy('code');
        $equityPlugAccount = $this->accounts->accountOrNull('owners_equity');

        $normalized = [];
        $errors = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($rawRows as $index => $raw) {
            $rowNum = $index + 2;
            $dateStr = $this->parseDateString($raw['cutover_date'] ?? '');
            $code = trim((string) ($raw['account_code'] ?? ''));
            $debit = $this->parseNonNegativeFloat($raw['debit'] ?? '0');
            $credit = $this->parseNonNegativeFloat($raw['credit'] ?? '0');
            $desc = trim((string) ($raw['description'] ?? '')) ?: 'Legacy opening balance cutover';

            if ($dateStr === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'cutover_date', 'message' => 'Valid YYYY-MM-DD cutover_date is required.'];
            } elseif (! $this->hasOpenFiscalPeriod($dateStr)) {
                $errors[] = ['row' => $rowNum, 'field' => 'cutover_date', 'message' => "No open Fiscal Period covers {$dateStr}. Open or create the fiscal year/period first."];
            }

            $account = $code !== '' ? $accountsByCode->get($code) : null;
            if ($account === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'account_code', 'message' => "Active GL account code '{$code}' was not found."];
            }

            if ($debit === null || $credit === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'debit/credit', 'message' => 'Debit and credit must be valid non-negative numbers.'];
                $debit = $debit ?? 0.0;
                $credit = $credit ?? 0.0;
            } elseif (($debit <= 0 && $credit <= 0) || ($debit > 0 && $credit > 0)) {
                $errors[] = ['row' => $rowNum, 'field' => 'debit/credit', 'message' => 'Each row must specify either a positive debit OR a positive credit, not both or zero.'];
            }

            $totalDebit = round($totalDebit + $debit, 2);
            $totalCredit = round($totalCredit + $credit, 2);

            $normalized[] = [
                'row_number' => $rowNum,
                'cutover_date' => $dateStr ?? ($raw['cutover_date'] ?? ''),
                'account_code' => $code,
                'account_id' => $account?->id,
                'account_name' => $account?->name,
                'debit' => $debit,
                'credit' => $credit,
                'description' => $desc,
            ];
        }

        $diff = round($totalDebit - $totalCredit, 2);
        if (abs($diff) >= 0.01 && $equityPlugAccount === null) {
            $errors[] = [
                'row' => 2,
                'field' => 'balance',
                'message' => "Trial balance is out of balance by {$diff} ETB and system account 3000 (Owner's Equity) is missing.",
            ];
        }

        $summary = [
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'equity_plug_amount' => abs($diff) >= 0.01 ? abs($diff) : 0.0,
            'equity_plug_side' => abs($diff) < 0.01 ? null : ($diff > 0 ? 'credit' : 'debit'),
            'equity_plug_account' => abs($diff) >= 0.01 && $equityPlugAccount ? "3000 — {$equityPlugAccount->name}" : null,
        ];

        return [$normalized, $errors, $summary];
    }

    /**
     * @param  list<array<string, string>>  $rawRows
     * @return array{0: list<array<string, mixed>>, 1: list<array{row: int, field: string, message: string}>, 2: array<string, mixed>}
     */
    private function validateAccounts(array $rawRows): array
    {
        $existingByCode = FinanceAccount::withTrashed()->get()->keyBy('code');
        $seenCodes = [];
        $normalized = [];
        $errors = [];
        $validTypes = array_map(static fn (AccountType $t): string => $t->value, AccountType::cases());

        foreach ($rawRows as $index => $raw) {
            $rowNum = $index + 2;
            $code = trim((string) ($raw['code'] ?? ''));
            $name = trim((string) ($raw['name'] ?? ''));
            $type = strtolower(trim((string) ($raw['type'] ?? '')));
            $normalBalance = strtolower(trim((string) ($raw['normal_balance'] ?? '')));
            $isCash = $this->parseBoolean($raw['is_cash_account'] ?? 'no');
            $description = trim((string) ($raw['description'] ?? '')) ?: null;

            if ($code === '' || strlen($code) > 32) {
                $errors[] = ['row' => $rowNum, 'field' => 'code', 'message' => 'Account code is required (max 32 chars).'];
            } elseif (isset($seenCodes[$code])) {
                $errors[] = ['row' => $rowNum, 'field' => 'code', 'message' => "Duplicate account code '{$code}' in uploaded file."];
            } else {
                $seenCodes[$code] = true;
            }

            if ($name === '' || strlen($name) > 190) {
                $errors[] = ['row' => $rowNum, 'field' => 'name', 'message' => 'Account name is required (max 190 chars).'];
            }

            if (! in_array($type, $validTypes, true)) {
                $errors[] = ['row' => $rowNum, 'field' => 'type', 'message' => 'Type must be one of: '.implode(', ', $validTypes).'.'];
            }

            if ($normalBalance === '' && in_array($type, $validTypes, true)) {
                $normalBalance = in_array($type, ['asset', 'expense'], true) ? 'debit' : 'credit';
            } elseif (! in_array($normalBalance, ['debit', 'credit'], true)) {
                $errors[] = ['row' => $rowNum, 'field' => 'normal_balance', 'message' => 'normal_balance must be debit or credit.'];
            }

            /** @var FinanceAccount|null $existing */
            $existing = $code !== '' ? $existingByCode->get($code) : null;
            if ($existing !== null && $existing->is_system) {
                $errors[] = ['row' => $rowNum, 'field' => 'code', 'message' => "Account '{$code}' is a protected system account and cannot be overwritten via bulk import."];
            }

            $normalized[] = [
                'row_number' => $rowNum,
                'code' => $code,
                'name' => $name,
                'type' => $type,
                'normal_balance' => $normalBalance,
                'is_cash_account' => $type === 'asset' ? $isCash : false,
                'description' => $description,
                'action' => $existing ? 'update' : 'create',
            ];
        }

        return [
            $normalized,
            $errors,
            [
                'to_create' => collect($normalized)->where('action', 'create')->count(),
                'to_update' => collect($normalized)->where('action', 'update')->count(),
            ],
        ];
    }

    /**
     * @param  list<array<string, string>>  $rawRows
     * @return array{0: list<array<string, mixed>>, 1: list<array{row: int, field: string, message: string}>, 2: array<string, mixed>}
     */
    private function validateVendors(array $rawRows): array
    {
        $accountsByCode = FinanceAccount::query()->active()->get()->keyBy('code');
        $normalized = [];
        $errors = [];

        foreach ($rawRows as $index => $raw) {
            $rowNum = $index + 2;
            $name = trim((string) ($raw['name'] ?? ''));
            $taxId = trim((string) ($raw['tax_id'] ?? '')) ?: null;
            $email = trim((string) ($raw['email'] ?? '')) ?: null;
            $phone = trim((string) ($raw['phone'] ?? '')) ?: null;
            $termsRaw = trim((string) ($raw['payment_terms_days'] ?? '30'));
            $currency = strtoupper(trim((string) ($raw['currency'] ?? 'ETB')) ?: 'ETB');
            $expCode = trim((string) ($raw['default_expense_account_code'] ?? ''));
            $address = trim((string) ($raw['address'] ?? '')) ?: null;
            $notes = trim((string) ($raw['notes'] ?? '')) ?: null;

            if ($name === '' || strlen($name) > 190) {
                $errors[] = ['row' => $rowNum, 'field' => 'name', 'message' => 'Vendor name is required (max 190 chars).'];
            }

            if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = ['row' => $rowNum, 'field' => 'email', 'message' => "Invalid email address '{$email}'."];
            }

            $terms = is_numeric($termsRaw) ? (int) $termsRaw : -1;
            if ($terms < 0 || $terms > 365) {
                $errors[] = ['row' => $rowNum, 'field' => 'payment_terms_days', 'message' => 'payment_terms_days must be between 0 and 365.'];
                $terms = 30;
            }

            $expAccount = null;
            if ($expCode !== '') {
                $expAccount = $accountsByCode->get($expCode);
                if ($expAccount === null) {
                    $errors[] = ['row' => $rowNum, 'field' => 'default_expense_account_code', 'message' => "Active GL account '{$expCode}' was not found."];
                }
            }

            $normalized[] = [
                'row_number' => $rowNum,
                'name' => $name,
                'tax_id' => $taxId,
                'email' => $email,
                'phone' => $phone,
                'payment_terms_days' => $terms,
                'currency' => $currency,
                'default_expense_account_code' => $expCode ?: null,
                'default_expense_account_id' => $expAccount?->id,
                'address' => $address,
                'notes' => $notes,
            ];
        }

        return [$normalized, $errors, ['vendor_rows' => count($normalized)]];
    }

    /**
     * @param  list<array<string, string>>  $rawRows
     * @return array{0: list<array<string, mixed>>, 1: list<array{row: int, field: string, message: string}>, 2: array<string, mixed>}
     */
    private function validateInvoices(array $rawRows): array
    {
        $accountsByCode = FinanceAccount::query()->active()->get()->keyBy('code');
        $taxRatesByCode = FinanceTaxRate::query()->active()->get()->keyBy(fn (FinanceTaxRate $r): string => strtoupper($r->code));

        $normalized = [];
        $errors = [];
        $grossSubtotal = 0.0;

        foreach ($rawRows as $index => $raw) {
            $rowNum = $index + 2;
            $legacyRef = trim((string) ($raw['legacy_invoice_ref'] ?? ''));
            $customerName = trim((string) ($raw['customer_name'] ?? ''));
            $customerTin = trim((string) ($raw['customer_tin'] ?? '')) ?: null;
            $customerEmail = trim((string) ($raw['customer_email'] ?? '')) ?: null;
            $issueDate = $this->parseDateString($raw['issue_date'] ?? '');
            $dueDate = $this->parseDateString($raw['due_date'] ?? '');
            $description = trim((string) ($raw['description'] ?? ''));
            $qty = $this->parsePositiveFloat($raw['quantity'] ?? '');
            $unitPrice = $this->parsePositiveFloat($raw['unit_price'] ?? '');
            $taxCode = strtoupper(trim((string) ($raw['tax_code'] ?? '')));
            $revCode = trim((string) ($raw['revenue_account_code'] ?? '')) ?: $this->defaultRevenueCode();
            $currency = strtoupper(trim((string) ($raw['currency'] ?? 'ETB')) ?: 'ETB');

            if ($customerName === '') {
                $errors[] = ['row' => $rowNum, 'field' => 'customer_name', 'message' => 'customer_name is required.'];
            }

            if ($customerEmail !== null && filter_var($customerEmail, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = ['row' => $rowNum, 'field' => 'customer_email', 'message' => "Invalid customer_email '{$customerEmail}'."];
            }

            if ($issueDate === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'issue_date', 'message' => 'Valid YYYY-MM-DD issue_date is required.'];
            } elseif (! $this->hasOpenFiscalPeriod($issueDate)) {
                $errors[] = ['row' => $rowNum, 'field' => 'issue_date', 'message' => "No open Fiscal Period covers issue_date {$issueDate}."];
            }

            if ($dueDate === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'due_date', 'message' => 'Valid YYYY-MM-DD due_date is required.'];
            } elseif ($issueDate !== null && $dueDate < $issueDate) {
                $errors[] = ['row' => $rowNum, 'field' => 'due_date', 'message' => 'due_date must be on or after issue_date.'];
            }

            if ($description === '') {
                $errors[] = ['row' => $rowNum, 'field' => 'description', 'message' => 'Line description is required.'];
            }

            if ($qty === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'quantity', 'message' => 'quantity must be greater than 0.'];
                $qty = 0.0;
            }

            if ($unitPrice === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'unit_price', 'message' => 'unit_price must be greater than 0.'];
                $unitPrice = 0.0;
            }

            $taxRate = null;
            if ($taxCode !== '') {
                $taxRate = $taxRatesByCode->get($taxCode);
                if ($taxRate === null) {
                    $errors[] = ['row' => $rowNum, 'field' => 'tax_code', 'message' => "Active tax_code '{$taxCode}' was not found."];
                }
            }

            $revAccount = $accountsByCode->get($revCode);
            if ($revAccount === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'revenue_account_code', 'message' => "Active revenue account '{$revCode}' was not found."];
            }

            $lineSubtotal = round($qty * $unitPrice, 2);
            $grossSubtotal = round($grossSubtotal + $lineSubtotal, 2);

            $normalized[] = [
                'row_number' => $rowNum,
                'group_key' => $legacyRef !== '' ? "REF:{$legacyRef}" : "ROW:{$rowNum}",
                'legacy_invoice_ref' => $legacyRef ?: null,
                'customer_name' => $customerName,
                'customer_tin' => $customerTin,
                'customer_email' => $customerEmail,
                'issue_date' => $issueDate ?? ($raw['issue_date'] ?? ''),
                'due_date' => $dueDate ?? ($raw['due_date'] ?? ''),
                'description' => $description,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'tax_code' => $taxCode ?: null,
                'tax_rate_id' => $taxRate?->id,
                'revenue_account_code' => $revCode,
                'account_id' => $revAccount?->id,
                'currency' => $currency,
            ];
        }

        return [
            $normalized,
            $errors,
            [
                'invoice_count' => collect($normalized)->pluck('group_key')->unique()->count(),
                'subtotal_estimate' => $grossSubtotal,
            ],
        ];
    }

    /**
     * @param  list<array<string, string>>  $rawRows
     * @return array{0: list<array<string, mixed>>, 1: list<array{row: int, field: string, message: string}>, 2: array<string, mixed>}
     */
    private function validateBills(array $rawRows): array
    {
        $accountsByCode = FinanceAccount::query()->active()->get()->keyBy('code');
        $taxRatesByCode = FinanceTaxRate::query()->active()->get()->keyBy(fn (FinanceTaxRate $r): string => strtoupper($r->code));

        $normalized = [];
        $errors = [];
        $grossSubtotal = 0.0;

        foreach ($rawRows as $index => $raw) {
            $rowNum = $index + 2;
            $vendorRef = trim((string) ($raw['vendor_reference'] ?? ''));
            $vendorName = trim((string) ($raw['vendor_name'] ?? ''));
            $vendorTin = trim((string) ($raw['vendor_tin'] ?? '')) ?: null;
            $billDate = $this->parseDateString($raw['bill_date'] ?? '');
            $dueDate = $this->parseDateString($raw['due_date'] ?? '');
            $description = trim((string) ($raw['description'] ?? ''));
            $qty = $this->parsePositiveFloat($raw['quantity'] ?? '');
            $unitPrice = $this->parsePositiveFloat($raw['unit_price'] ?? '');
            $taxCode = strtoupper(trim((string) ($raw['tax_code'] ?? '')));
            $expCode = trim((string) ($raw['expense_account_code'] ?? '')) ?: '5000';
            $currency = strtoupper(trim((string) ($raw['currency'] ?? 'ETB')) ?: 'ETB');

            if ($vendorName === '') {
                $errors[] = ['row' => $rowNum, 'field' => 'vendor_name', 'message' => 'vendor_name is required.'];
            }

            if ($billDate === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'bill_date', 'message' => 'Valid YYYY-MM-DD bill_date is required.'];
            } elseif (! $this->hasOpenFiscalPeriod($billDate)) {
                $errors[] = ['row' => $rowNum, 'field' => 'bill_date', 'message' => "No open Fiscal Period covers bill_date {$billDate}."];
            }

            if ($dueDate === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'due_date', 'message' => 'Valid YYYY-MM-DD due_date is required.'];
            } elseif ($billDate !== null && $dueDate < $billDate) {
                $errors[] = ['row' => $rowNum, 'field' => 'due_date', 'message' => 'due_date must be on or after bill_date.'];
            }

            if ($description === '') {
                $errors[] = ['row' => $rowNum, 'field' => 'description', 'message' => 'Line description is required.'];
            }

            if ($qty === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'quantity', 'message' => 'quantity must be greater than 0.'];
                $qty = 0.0;
            }

            if ($unitPrice === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'unit_price', 'message' => 'unit_price must be greater than 0.'];
                $unitPrice = 0.0;
            }

            $taxRate = null;
            if ($taxCode !== '') {
                $taxRate = $taxRatesByCode->get($taxCode);
                if ($taxRate === null) {
                    $errors[] = ['row' => $rowNum, 'field' => 'tax_code', 'message' => "Active tax_code '{$taxCode}' was not found."];
                }
            }

            $expAccount = $accountsByCode->get($expCode);
            if ($expAccount === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'expense_account_code', 'message' => "Active expense account '{$expCode}' was not found."];
            }

            $lineSubtotal = round($qty * $unitPrice, 2);
            $grossSubtotal = round($grossSubtotal + $lineSubtotal, 2);

            $normalized[] = [
                'row_number' => $rowNum,
                'group_key' => $vendorRef !== '' ? "REF:{$vendorName}:{$vendorRef}" : "ROW:{$rowNum}",
                'vendor_reference' => $vendorRef ?: null,
                'vendor_name' => $vendorName,
                'vendor_tin' => $vendorTin,
                'bill_date' => $billDate ?? ($raw['bill_date'] ?? ''),
                'due_date' => $dueDate ?? ($raw['due_date'] ?? ''),
                'description' => $description,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'tax_code' => $taxCode ?: null,
                'tax_rate_id' => $taxRate?->id,
                'expense_account_code' => $expCode,
                'account_id' => $expAccount?->id,
                'currency' => $currency,
            ];
        }

        return [
            $normalized,
            $errors,
            [
                'bill_count' => collect($normalized)->pluck('group_key')->unique()->count(),
                'subtotal_estimate' => $grossSubtotal,
            ],
        ];
    }

    /**
     * @param  list<array<string, string>>  $rawRows
     * @return array{0: list<array<string, mixed>>, 1: list<array{row: int, field: string, message: string}>, 2: array<string, mixed>}
     */
    private function validateJournals(array $rawRows): array
    {
        $accountsByCode = FinanceAccount::query()->active()->get()->keyBy('code');
        $costCentersByCode = FinanceCostCenter::query()->active()->get()->keyBy('code');

        $normalized = [];
        $errors = [];
        $groups = [];

        foreach ($rawRows as $index => $raw) {
            $rowNum = $index + 2;
            $group = trim((string) ($raw['entry_group'] ?? ''));
            $entryDate = $this->parseDateString($raw['entry_date'] ?? '');
            $entryDesc = trim((string) ($raw['entry_description'] ?? ''));
            $code = trim((string) ($raw['account_code'] ?? ''));
            $debit = $this->parseNonNegativeFloat($raw['debit'] ?? '0');
            $credit = $this->parseNonNegativeFloat($raw['credit'] ?? '0');
            $lineDesc = trim((string) ($raw['line_description'] ?? '')) ?: null;
            $ccCode = trim((string) ($raw['cost_center_code'] ?? ''));

            if ($group === '') {
                $errors[] = ['row' => $rowNum, 'field' => 'entry_group', 'message' => 'entry_group identifier is required to group journal lines.'];
            }

            if ($entryDate === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'entry_date', 'message' => 'Valid YYYY-MM-DD entry_date is required.'];
            } elseif (! $this->hasOpenFiscalPeriod($entryDate)) {
                $errors[] = ['row' => $rowNum, 'field' => 'entry_date', 'message' => "No open Fiscal Period covers entry_date {$entryDate}."];
            }

            if ($entryDesc === '') {
                $errors[] = ['row' => $rowNum, 'field' => 'entry_description', 'message' => 'entry_description is required.'];
            }

            $account = $code !== '' ? $accountsByCode->get($code) : null;
            if ($account === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'account_code', 'message' => "Active GL account '{$code}' was not found."];
            }

            $costCenter = null;
            if ($ccCode !== '') {
                $costCenter = $costCentersByCode->get($ccCode);
                if ($costCenter === null) {
                    $errors[] = ['row' => $rowNum, 'field' => 'cost_center_code', 'message' => "Active cost center '{$ccCode}' was not found."];
                }
            }

            if ($debit === null || $credit === null) {
                $errors[] = ['row' => $rowNum, 'field' => 'debit/credit', 'message' => 'Debit and credit must be non-negative numbers.'];
                $debit = $debit ?? 0.0;
                $credit = $credit ?? 0.0;
            } elseif (($debit <= 0 && $credit <= 0) || ($debit > 0 && $credit > 0)) {
                $errors[] = ['row' => $rowNum, 'field' => 'debit/credit', 'message' => 'Each line must have either a positive debit OR a positive credit.'];
            }

            if ($group !== '') {
                $groups[$group]['rows'][] = $rowNum;
                $groups[$group]['dates'][$entryDate ?? 'invalid'] = true;
                $groups[$group]['debit'] = round(($groups[$group]['debit'] ?? 0.0) + $debit, 2);
                $groups[$group]['credit'] = round(($groups[$group]['credit'] ?? 0.0) + $credit, 2);
            }

            $normalized[] = [
                'row_number' => $rowNum,
                'entry_group' => $group,
                'entry_date' => $entryDate ?? ($raw['entry_date'] ?? ''),
                'entry_description' => $entryDesc,
                'account_code' => $code,
                'account_id' => $account?->id,
                'debit' => $debit,
                'credit' => $credit,
                'line_description' => $lineDesc,
                'cost_center_code' => $ccCode ?: null,
                'cost_center_id' => $costCenter?->id,
            ];
        }

        foreach ($groups as $groupName => $meta) {
            $firstRow = $meta['rows'][0];
            if (count($meta['rows']) < 2) {
                $errors[] = ['row' => $firstRow, 'field' => 'entry_group', 'message' => "Journal group '{$groupName}' must contain at least 2 lines."];
            }
            if (count($meta['dates']) > 1) {
                $errors[] = ['row' => $firstRow, 'field' => 'entry_date', 'message' => "All lines in journal group '{$groupName}' must share the same entry_date."];
            }
            if (abs($meta['debit'] - $meta['credit']) >= 0.01) {
                $errors[] = [
                    'row' => $firstRow,
                    'field' => 'balance',
                    'message' => "Journal group '{$groupName}' is out of balance (Debit {$meta['debit']} vs Credit {$meta['credit']}).",
                ];
            }
        }

        return [
            $normalized,
            $errors,
            [
                'journal_count' => count($groups),
                'total_debit' => round((float) collect($normalized)->sum('debit'), 2),
                'total_credit' => round((float) collect($normalized)->sum('credit'), 2),
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function commitOpeningBalances(array $rows, FinanceImportBatch $batch, User $actor): array
    {
        $equityAccount = FinanceAccount::query()->where('code', '3000')->first();
        $byDate = collect($rows)->groupBy(fn (array $r): string => (string) $r['cutover_date']);
        $entryNumbers = [];

        foreach ($byDate as $date => $dateRows) {
            $lines = [];
            $debitSum = 0.0;
            $creditSum = 0.0;

            foreach ($dateRows as $row) {
                $debit = round((float) $row['debit'], 2);
                $credit = round((float) $row['credit'], 2);
                $debitSum = round($debitSum + $debit, 2);
                $creditSum = round($creditSum + $credit, 2);

                $lines[] = [
                    'account_id' => (int) $row['account_id'],
                    'description' => (string) $row['description'],
                    'debit' => $debit,
                    'credit' => $credit,
                ];
            }

            $diff = round($debitSum - $creditSum, 2);
            if (abs($diff) >= 0.01) {
                if ($equityAccount === null) {
                    throw ValidationException::withMessages([
                        'batch' => 'System account 3000 (Owner Equity) is required to balance the opening cutover entry.',
                    ]);
                }

                $lines[] = [
                    'account_id' => $equityAccount->id,
                    'description' => "Opening balance equity auto-plug ({$batch->batch_number})",
                    'debit' => $diff < 0 ? abs($diff) : 0.0,
                    'credit' => $diff > 0 ? abs($diff) : 0.0,
                ];
            }

            $entry = $this->journals->post(
                entryDate: $date,
                description: "Opening Trial Balance Cutover ({$batch->batch_number})",
                lines: $lines,
                actor: $actor,
                referenceType: 'legacy_opening_balance',
                referenceId: (int) $batch->id,
                currency: 'ETB',
            );

            $entryNumbers[] = $entry->entry_number;
        }

        return ['posted_journals' => $entryNumbers];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function commitAccounts(array $rows, User $actor): array
    {
        $created = 0;
        $updated = 0;

        foreach ($rows as $row) {
            $existing = FinanceAccount::withTrashed()->where('code', (string) $row['code'])->lockForUpdate()->first();

            if ($existing !== null) {
                if ($existing->is_system) {
                    throw ValidationException::withMessages([
                        'batch' => "System account {$existing->code} cannot be modified.",
                    ]);
                }
                if ($existing->trashed()) {
                    $existing->restore();
                }
                $existing->update([
                    'name' => (string) $row['name'],
                    'type' => (string) $row['type'],
                    'normal_balance' => (string) $row['normal_balance'],
                    'is_cash_account' => (bool) $row['is_cash_account'],
                    'is_active' => true,
                    'description' => $row['description'],
                ]);
                $updated++;
            } else {
                FinanceAccount::query()->create([
                    'code' => (string) $row['code'],
                    'name' => (string) $row['name'],
                    'type' => (string) $row['type'],
                    'normal_balance' => (string) $row['normal_balance'],
                    'currency' => 'ETB',
                    'is_system' => false,
                    'is_cash_account' => (bool) $row['is_cash_account'],
                    'is_active' => true,
                    'description' => $row['description'],
                    'created_by' => $actor->getKey(),
                ]);
                $created++;
            }
        }

        return ['created' => $created, 'updated' => $updated];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function commitVendors(array $rows, User $actor): array
    {
        $created = 0;
        $updated = 0;

        foreach ($rows as $row) {
            $vendor = $this->findExistingVendor((string) $row['name'], $row['tax_id'] ? (string) $row['tax_id'] : null);

            $payload = [
                'name' => (string) $row['name'],
                'tax_id' => $row['tax_id'],
                'email' => $row['email'],
                'phone' => $row['phone'],
                'address' => $row['address'],
                'default_expense_account_id' => $row['default_expense_account_id'],
                'payment_terms_days' => (int) $row['payment_terms_days'],
                'currency' => (string) $row['currency'],
                'notes' => $row['notes'],
            ];

            if ($vendor !== null) {
                $this->bills->updateVendor($vendor, $payload);
                $updated++;
            } else {
                $this->bills->createVendor($payload, $actor);
                $created++;
            }
        }

        return ['created' => $created, 'updated' => $updated];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function commitInvoices(array $rows, User $actor): array
    {
        $grouped = collect($rows)->groupBy(fn (array $r): string => (string) $r['group_key']);
        $invoiceNumbers = [];

        foreach ($grouped as $groupRows) {
            $first = $groupRows->first();
            $customer = $this->resolveOrCreateOrganizationalCustomer(
                name: (string) $first['customer_name'],
                tin: $first['customer_tin'] ? (string) $first['customer_tin'] : null,
                email: $first['customer_email'] ? (string) $first['customer_email'] : null,
                actor: $actor,
            );

            $items = $groupRows->map(static fn (array $r): array => [
                'description' => (string) $r['description'],
                'quantity' => (float) $r['quantity'],
                'unit_price' => (float) $r['unit_price'],
                'discount_amount' => 0,
                'tax_rate_id' => $r['tax_rate_id'],
                'account_id' => $r['account_id'],
            ])->values()->all();

            $legacyRef = $first['legacy_invoice_ref'] ? "Legacy Invoice Ref: {$first['legacy_invoice_ref']}" : 'Imported from legacy system';

            $draft = $this->invoices->createDraft([
                'customer_id' => $customer->id,
                'issue_date' => (string) $first['issue_date'],
                'due_date' => (string) $first['due_date'],
                'currency' => (string) $first['currency'],
                'notes' => $legacyRef,
                'items' => $items,
            ], $actor);

            $sent = $this->invoices->send($draft, $actor);
            $invoiceNumbers[] = $sent->invoice_number;
        }

        return ['imported_invoices' => $invoiceNumbers];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function commitBills(array $rows, User $actor): array
    {
        $grouped = collect($rows)->groupBy(fn (array $r): string => (string) $r['group_key']);
        $billNumbers = [];

        foreach ($grouped as $groupRows) {
            $first = $groupRows->first();
            $vendor = $this->findExistingVendor(
                (string) $first['vendor_name'],
                $first['vendor_tin'] ? (string) $first['vendor_tin'] : null,
            ) ?? $this->bills->createVendor([
                'name' => (string) $first['vendor_name'],
                'tax_id' => $first['vendor_tin'],
                'currency' => (string) $first['currency'],
                'payment_terms_days' => 30,
            ], $actor);

            $items = $groupRows->map(static fn (array $r): array => [
                'description' => (string) $r['description'],
                'quantity' => (float) $r['quantity'],
                'unit_price' => (float) $r['unit_price'],
                'tax_rate_id' => $r['tax_rate_id'],
                'account_id' => $r['account_id'],
            ])->values()->all();

            $draft = $this->bills->createDraft([
                'vendor_id' => $vendor->id,
                'vendor_reference' => $first['vendor_reference'],
                'bill_date' => (string) $first['bill_date'],
                'due_date' => (string) $first['due_date'],
                'currency' => (string) $first['currency'],
                'notes' => 'Imported from legacy system',
                'items' => $items,
            ], $actor);

            $posted = $this->bills->post($draft, $actor);
            $billNumbers[] = $posted->bill_number;
        }

        return ['imported_bills' => $billNumbers];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function commitJournals(array $rows, FinanceImportBatch $batch, User $actor): array
    {
        $grouped = collect($rows)->groupBy(fn (array $r): string => (string) $r['entry_group']);
        $entryNumbers = [];

        foreach ($grouped as $groupName => $groupRows) {
            $first = $groupRows->first();
            $lines = $groupRows->map(static fn (array $r): array => [
                'account_id' => (int) $r['account_id'],
                'cost_center_id' => $r['cost_center_id'] ? (int) $r['cost_center_id'] : null,
                'description' => $r['line_description'] ?: (string) $r['entry_description'],
                'debit' => (float) $r['debit'],
                'credit' => (float) $r['credit'],
            ])->values()->all();

            $entry = $this->journals->post(
                entryDate: (string) $first['entry_date'],
                description: "[{$groupName}] ".(string) $first['entry_description'],
                lines: $lines,
                actor: $actor,
                referenceType: 'legacy_journal_import',
                referenceId: (int) $batch->id,
                currency: 'ETB',
            );

            $entryNumbers[] = $entry->entry_number;
        }

        return ['posted_journals' => $entryNumbers];
    }

    /**
     * Resolve or create an Organization and its single Organizational Customer (strictly preserving XOR invariant).
     */
    private function resolveOrCreateOrganizationalCustomer(
        string $name,
        ?string $tin,
        ?string $email,
        User $actor,
    ): Customer {
        $orgQuery = Organization::query();
        $organization = null;

        if ($tin !== null && $tin !== '') {
            $organization = (clone $orgQuery)->where('tax_identifier', $tin)->lockForUpdate()->first();
        }

        if ($organization === null) {
            $organization = Organization::query()
                ->whereRaw('LOWER(name) = ?', [strtolower($name)])
                ->lockForUpdate()
                ->first();
        }

        if ($organization === null) {
            $organization = Organization::query()->create([
                'number' => $this->ids->next('crm_organization'),
                'name' => $name,
                'legal_name' => $name,
                'tax_identifier' => $tin,
                'email' => $email,
                'country' => 'Ethiopia',
                'country_code' => 'ET',
                'is_active' => true,
                'owner_id' => $actor->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'updated_by_user_id' => $actor->getKey(),
            ]);
        }

        $customer = Customer::withTrashed()
            ->where('organization_id', $organization->id)
            ->lockForUpdate()
            ->first();

        if ($customer !== null) {
            if ($customer->trashed()) {
                $customer->restore();
            }

            return $customer;
        }

        return Customer::query()->create([
            'number' => $this->ids->next('crm_customer'),
            'party_type' => CustomerPartyType::Organization->value,
            'organization_id' => $organization->id,
            'contact_id' => null,
            'status' => CustomerStatus::Active->value,
            'customer_since' => now()->toDateString(),
            'notes' => 'Created during Finance legacy invoice cutover import.',
            'owner_id' => $actor->getKey(),
            'assigned_to_id' => $actor->getKey(),
            'created_by_user_id' => $actor->getKey(),
            'updated_by_user_id' => $actor->getKey(),
        ]);
    }

    private function findExistingVendor(string $name, ?string $taxId): ?FinanceVendor
    {
        if ($taxId !== null && $taxId !== '') {
            $byTin = FinanceVendor::query()->where('tax_id', $taxId)->lockForUpdate()->first();
            if ($byTin !== null) {
                return $byTin;
            }
        }

        return FinanceVendor::query()
            ->whereRaw('LOWER(name) = ?', [strtolower($name)])
            ->lockForUpdate()
            ->first();
    }

    private function defaultRevenueCode(): string
    {
        return (string) config('finance.system_accounts.revenue.code', '4000');
    }

    private function hasOpenFiscalPeriod(string $date): bool
    {
        return FinanceFiscalPeriod::query()
            ->where('status', FiscalPeriodStatus::Open->value)
            ->whereDate('starts_on', '<=', $date)
            ->whereDate('ends_on', '>=', $date)
            ->exists();
    }

    private function parseDateString(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        try {
            $parsed = CarbonImmutable::parse($trimmed);

            return $parsed->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function parseNonNegativeFloat(string $raw): ?float
    {
        $cleaned = str_replace([',', ' '], '', trim($raw));
        if ($cleaned === '') {
            return 0.0;
        }
        if (! is_numeric($cleaned)) {
            return null;
        }
        $val = round((float) $cleaned, 2);

        return $val >= 0 ? $val : null;
    }

    private function parsePositiveFloat(string $raw): ?float
    {
        $cleaned = str_replace([',', ' '], '', trim($raw));
        if ($cleaned === '' || ! is_numeric($cleaned)) {
            return null;
        }
        $val = round((float) $cleaned, 4);

        return $val > 0 ? $val : null;
    }

    private function parseBoolean(string $raw): bool
    {
        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'y'], true);
    }

    /**
     * @return list<list<string>>
     */
    private function sampleRowsFor(string $type): array
    {
        $today = now()->toDateString();
        $due = now()->addDays(30)->toDateString();

        return match ($type) {
            self::TYPE_OPENING_BALANCES => [
                [$today, '1000', '500000.00', '0.00', 'Opening Cash & Bank balance from legacy ERP'],
                [$today, '3000', '0.00', '500000.00', 'Opening Owner Equity / Retained Earnings balance'],
            ],
            self::TYPE_ACCOUNTS => [
                ['1025', 'Awash Bank — Corporate Current', 'asset', 'debit', 'yes', 'Operational bank account'],
                ['5450', 'Cloud Hosting & Infrastructure', 'expense', 'debit', 'no', 'Data center & cloud hosting'],
            ],
            self::TYPE_VENDORS => [
                ['Ethio Telecom Enterprise', '0001234567', 'billing@ethiotelecom.et', '+251115515777', '30', 'ETB', '5000', 'Churchill Ave, Addis Ababa', 'Legacy AP telecom supplier'],
                ['Abyssinia Stationery PLC', '0049876543', 'sales@abyssiniastationery.com', '+251911223344', '15', 'ETB', '5000', 'Bole Rd, Addis Ababa', 'Office supplies supplier'],
            ],
            self::TYPE_INVOICES => [
                ['OLD-INV-001', 'Hibret Bank S.C.', '0011223344', 'ap@hibretbank.com.et', $today, $due, 'Annual ERP Support Cutover Balance', '1', '120000.00', 'VAT15', '4000', 'ETB'],
                ['OLD-INV-002', 'Dashen Bank S.C.', '0022334455', 'finance@dashenbanksc.com', $today, $due, 'Integration Milestone Unpaid AR', '1', '85000.00', '', '4000', 'ETB'],
            ],
            self::TYPE_BILLS => [
                ['SUP-8821', 'Ethio Telecom Enterprise', '0001234567', $today, $due, 'Dedicated Fiber Link Unpaid Bill', '1', '45000.00', 'VAT15', '5000', 'ETB'],
                ['SUP-9910', 'Abyssinia Stationery PLC', '0049876543', $today, $due, 'Print & Archival Supplies', '10', '1500.00', '', '5000', 'ETB'],
            ],
            self::TYPE_JOURNALS => [
                ['LEGACY-JE-01', $today, 'Prior system payroll accrual cutover', '5000', '180000.00', '0.00', 'Gross salary accrual', ''],
                ['LEGACY-JE-01', $today, 'Prior system payroll accrual cutover', '2000', '0.00', '180000.00', 'Net payable cutover', ''],
            ],
            default => [],
        };
    }
}
