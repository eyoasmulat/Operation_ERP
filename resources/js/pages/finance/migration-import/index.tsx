import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Download,
    Eye,
    FileSpreadsheet,
    FileUp,
    Scale,
    Trash2,
} from 'lucide-react';
import { useRef, useState, type ChangeEvent, type FormEvent, type ReactNode } from 'react';
import FlashMessage from '@/components/common/flash-message';
import { FormSection } from '@/components/common/form-page';
import PageHeader from '@/components/common/page-header';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';
import FormField from '@/components/ui/form-field';
import AppLayout from '@/layouts/app-layout';

type FiscalYearOption = {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
    status: string;
    legacy_gross_turnover: number | null;
    legacy_final_tax_amount: number | null;
};

type ImportTypeDef = {
    value: string;
    label: string;
    description: string;
    headers: string[];
};

type BatchValidationError = {
    row: number;
    field: string;
    message: string;
};

type ActiveBatch = {
    id: number;
    batch_number: string;
    import_type: string;
    original_filename: string;
    total_rows: number;
    valid_rows: number;
    error_rows: number;
    status: string;
    committed_at: string | null;
    rows: Array<Record<string, unknown>>;
    errors: BatchValidationError[];
    summary: Record<string, unknown>;
    commit_result: Record<string, unknown> | null;
};

type RecentBatchRow = {
    id: number;
    batch_number: string;
    import_type: string;
    original_filename: string;
    total_rows: number;
    valid_rows: number;
    error_rows: number;
    status: string;
    committed_at: string | null;
    created_at: string | null;
    creator_name: string | null;
};

type Props = {
    fiscalYears: FiscalYearOption[];
    importTypes: ImportTypeDef[];
    activeBatch: ActiveBatch | null;
    recentBatches: RecentBatchRow[];
    can: { manage: boolean };
};

function fmtEtb(amount: number): string {
    return `${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ETB`;
}

export default function FinanceMigrationImportIndex({
    fiscalYears,
    importTypes,
    activeBatch,
    recentBatches,
    can,
}: Props) {
    const defaultFy = fiscalYears.length > 1 ? fiscalYears[1] : fiscalYears[0] ?? null;

    const baselineForm = useForm({
        fiscal_year_id: defaultFy ? String(defaultFy.id) : '',
        legacy_gross_turnover:
            defaultFy?.legacy_gross_turnover !== null && defaultFy?.legacy_gross_turnover !== undefined
                ? String(defaultFy.legacy_gross_turnover)
                : '',
        legacy_final_tax_amount:
            defaultFy?.legacy_final_tax_amount !== null && defaultFy?.legacy_final_tax_amount !== undefined
                ? String(defaultFy.legacy_final_tax_amount)
                : '',
    });

    const uploadForm = useForm<{
        import_type: string;
        file: File | null;
    }>({
        import_type: activeBatch?.import_type ?? importTypes[0]?.value ?? 'opening_balances',
        file: null,
    });

    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const [commitDialogOpen, setCommitDialogOpen] = useState(false);
    const [discardDialogOpen, setDiscardDialogOpen] = useState(false);
    const [busyAction, setBusyAction] = useState(false);

    const selectedTypeDef =
        importTypes.find((t) => t.value === uploadForm.data.import_type) ?? importTypes[0];

    const activeBatchTypeDef = activeBatch
        ? importTypes.find((t) => t.value === activeBatch.import_type)
        : null;

    const parsedBaselineTax = Number(baselineForm.data.legacy_final_tax_amount || 0);
    const quarterlyInstallmentPreview =
        Number.isFinite(parsedBaselineTax) && parsedBaselineTax > 0
            ? parsedBaselineTax * 0.25
            : 0;

    function handleFiscalYearChange(fyId: string) {
        const fy = fiscalYears.find((item) => String(item.id) === fyId);
        baselineForm.setData({
            fiscal_year_id: fyId,
            legacy_gross_turnover:
                fy?.legacy_gross_turnover !== null && fy?.legacy_gross_turnover !== undefined
                    ? String(fy.legacy_gross_turnover)
                    : '',
            legacy_final_tax_amount:
                fy?.legacy_final_tax_amount !== null && fy?.legacy_final_tax_amount !== undefined
                    ? String(fy.legacy_final_tax_amount)
                    : '',
        });
    }

    function submitBaseline(e: FormEvent) {
        e.preventDefault();
        baselineForm.post('/finance/migration-import/legacy-tax-baseline', {
            preserveScroll: true,
        });
    }

    function handleFileChange(e: ChangeEvent<HTMLInputElement>) {
        const picked = e.target.files?.[0] ?? null;
        uploadForm.setData('file', picked);
    }

    function submitPreview(e: FormEvent) {
        e.preventDefault();
        uploadForm.post('/finance/migration-import/preview', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                uploadForm.setData('file', null);
                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }
            },
        });
    }

    function confirmCommit() {
        if (!activeBatch) {
            return;
        }
        setBusyAction(true);
        router.post(
            `/finance/migration-import/${activeBatch.id}/commit`,
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setBusyAction(false);
                    setCommitDialogOpen(false);
                },
            },
        );
    }

    function confirmDiscard() {
        if (!activeBatch) {
            return;
        }
        setBusyAction(true);
        router.delete(`/finance/migration-import/${activeBatch.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setBusyAction(false);
                setDiscardDialogOpen(false);
            },
        });
    }

    const previewColumns: string[] = activeBatch
        ? activeBatchTypeDef?.headers ??
          Object.keys(activeBatch.rows[0] ?? {}).filter((k) => !k.endsWith('_id') && k !== 'group_key')
        : [];

    return (
        <>
            <Head title="Legacy Import & Cutover — Finance" />
            <FlashMessage />

            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Legacy System Cutover & Bulk Import"
                    description="Onboard balances, prior-year Ethiopian tax baselines, accounts, vendors, open AR/AP, and historical journals from your previous accounting system with full dry-run validation."
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button asChild variant="outline" size="sm">
                                <Link href="/finance/tax-rules">
                                    <Scale className="mr-1.5 size-4" />
                                    Tax Rules & Liability
                                </Link>
                            </Button>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/finance/journals">General Ledger</Link>
                            </Button>
                        </div>
                    }
                />

                {/* 1. Prior Fiscal Year Tax Baseline */}
                <FormSection
                    title="1. Prior Fiscal Year Tax Baseline (From Previous System)"
                    description="Record your closed prior fiscal year's gross turnover and final Corporate Income Tax / MAT liability from your legacy system so Proclamation 1395/2025 25% Quarterly Advance CIT installments calculate accurately in Year 1."
                >
                    <form onSubmit={submitBaseline} className="space-y-4">
                        <div className="grid gap-4 md:grid-cols-3">
                            <FormField
                                label="Fiscal Year"
                                htmlFor="baseline_fy"
                                required
                                error={baselineForm.errors.fiscal_year_id}
                            >
                                <Select
                                    value={baselineForm.data.fiscal_year_id}
                                    onValueChange={handleFiscalYearChange}
                                    disabled={!can.manage || fiscalYears.length === 0}
                                >
                                    <SelectTrigger id="baseline_fy">
                                        <SelectValue placeholder="Select fiscal year" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {fiscalYears.map((fy) => (
                                            <SelectItem key={fy.id} value={String(fy.id)}>
                                                {fy.name} ({fy.starts_on} → {fy.ends_on})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>

                            <FormField
                                label="Legacy Gross Turnover (ETB)"
                                htmlFor="legacy_gross_turnover"
                                hint="Optional reference turnover from prior system"
                                error={baselineForm.errors.legacy_gross_turnover}
                            >
                                <Input
                                    id="legacy_gross_turnover"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    placeholder="0.00"
                                    value={baselineForm.data.legacy_gross_turnover}
                                    onChange={(e) =>
                                        baselineForm.setData('legacy_gross_turnover', e.target.value)
                                    }
                                    disabled={!can.manage}
                                />
                            </FormField>

                            <FormField
                                label="Legacy Final CIT / MAT Tax Assessed (ETB)"
                                htmlFor="legacy_final_tax_amount"
                                hint="Drives next fiscal year's 25% quarterly advance CIT"
                                error={baselineForm.errors.legacy_final_tax_amount}
                            >
                                <Input
                                    id="legacy_final_tax_amount"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    placeholder="0.00"
                                    value={baselineForm.data.legacy_final_tax_amount}
                                    onChange={(e) =>
                                        baselineForm.setData('legacy_final_tax_amount', e.target.value)
                                    }
                                    disabled={!can.manage}
                                />
                            </FormField>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm dark:border-slate-800 dark:bg-slate-900/40">
                            <div className="text-slate-600 dark:text-slate-300">
                                Resulting Next-Year Quarterly Advance CIT Installment (25%):{' '}
                                <span className="font-semibold text-slate-900 dark:text-white">
                                    {fmtEtb(quarterlyInstallmentPreview)}
                                </span>{' '}
                                per quarter
                            </div>
                            {can.manage && (
                                <Button type="submit" size="sm" disabled={baselineForm.processing}>
                                    {baselineForm.processing ? 'Saving...' : 'Save Prior-Year Baseline'}
                                </Button>
                            )}
                        </div>
                    </form>
                </FormSection>

                {/* 2. Bulk Spreadsheet Upload & Template Center */}
                <FormSection
                    title="2. Bulk CSV / Excel Import (Template → Dry-Run Preview → Commit)"
                    description="Download the official template for any Finance dataset, populate your records from the previous system, and run a zero-risk validation preview before anything is written to the ledger."
                >
                    <form onSubmit={submitPreview} className="space-y-5">
                        <div className="grid gap-4 md:grid-cols-2">
                            <FormField
                                label="Dataset to Import"
                                htmlFor="import_type"
                                required
                                error={uploadForm.errors.import_type}
                            >
                                <Select
                                    value={uploadForm.data.import_type}
                                    onValueChange={(val) => uploadForm.setData('import_type', val)}
                                >
                                    <SelectTrigger id="import_type">
                                        <SelectValue placeholder="Choose dataset" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {importTypes.map((item) => (
                                            <SelectItem key={item.value} value={item.value}>
                                                {item.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>

                            <FormField
                                label="Upload Populated Spreadsheet (.csv or .xlsx)"
                                htmlFor="import_file"
                                required
                                error={uploadForm.errors.file}
                            >
                                <Input
                                    ref={fileInputRef}
                                    id="import_file"
                                    type="file"
                                    accept=".csv,.xlsx"
                                    onChange={handleFileChange}
                                    disabled={!can.manage}
                                />
                            </FormField>
                        </div>

                        {selectedTypeDef && (
                            <div className="rounded-lg border border-blue-200/80 bg-blue-50/50 p-4 dark:border-blue-900/50 dark:bg-blue-950/20">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="space-y-2">
                                        <p className="text-sm font-medium text-slate-900 dark:text-slate-100">
                                            {selectedTypeDef.label}
                                        </p>
                                        <p className="text-xs text-slate-600 dark:text-slate-300">
                                            {selectedTypeDef.description}
                                        </p>
                                        <div className="flex flex-wrap items-center gap-1.5 pt-1">
                                            <span className="text-xs font-medium text-slate-500">
                                                Columns:
                                            </span>
                                            {selectedTypeDef.headers.map((col) => (
                                                <Badge key={col} variant="secondary" className="font-mono text-[11px]">
                                                    {col}
                                                </Badge>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button asChild type="button" variant="outline" size="sm">
                                            <a
                                                href={`/finance/migration-import/template/${selectedTypeDef.value}?format=csv`}
                                            >
                                                <Download className="mr-1.5 size-3.5" />
                                                CSV Template
                                            </a>
                                        </Button>
                                        <Button asChild type="button" variant="outline" size="sm">
                                            <a
                                                href={`/finance/migration-import/template/${selectedTypeDef.value}?format=xlsx`}
                                            >
                                                <FileSpreadsheet className="mr-1.5 size-3.5" />
                                                Excel (.xlsx) Template
                                            </a>
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        )}

                        {can.manage && (
                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={uploadForm.processing || !uploadForm.data.file}
                                >
                                    <FileUp className="mr-1.5 size-4" />
                                    {uploadForm.processing
                                        ? 'Validating Spreadsheet...'
                                        : 'Upload & Run Dry-Run Preview'}
                                </Button>
                            </div>
                        )}
                    </form>
                </FormSection>

                {/* 3. Active Dry-Run Preview / Committed Result */}
                {activeBatch && (
                    <FormSection
                        title={`Dry-Run Preview: ${activeBatch.batch_number} (${activeBatchTypeDef?.label ?? activeBatch.import_type})`}
                        description={`Source file: ${activeBatch.original_filename}`}
                    >
                        <div className="space-y-5">
                            <div className="grid gap-3 sm:grid-cols-4">
                                <div className="rounded-lg border p-3">
                                    <div className="text-xs text-slate-500">Batch Status</div>
                                    <div className="mt-1 flex items-center gap-2">
                                        <Badge
                                            variant={
                                                activeBatch.status === 'committed'
                                                    ? 'default'
                                                    : activeBatch.error_rows === 0
                                                      ? 'secondary'
                                                      : 'destructive'
                                            }
                                        >
                                            {activeBatch.status.toUpperCase()}
                                        </Badge>
                                    </div>
                                </div>
                                <div className="rounded-lg border p-3">
                                    <div className="text-xs text-slate-500">Total Data Rows</div>
                                    <div className="mt-1 text-lg font-semibold">
                                        {activeBatch.total_rows}
                                    </div>
                                </div>
                                <div className="rounded-lg border p-3">
                                    <div className="text-xs text-slate-500">Valid Rows</div>
                                    <div className="mt-1 text-lg font-semibold text-emerald-600">
                                        {activeBatch.valid_rows}
                                    </div>
                                </div>
                                <div className="rounded-lg border p-3">
                                    <div className="text-xs text-slate-500">Validation Errors</div>
                                    <div
                                        className={`mt-1 text-lg font-semibold ${
                                            activeBatch.error_rows > 0
                                                ? 'text-rose-600'
                                                : 'text-slate-700 dark:text-slate-200'
                                        }`}
                                    >
                                        {activeBatch.error_rows}
                                    </div>
                                </div>
                            </div>

                            {Number(activeBatch.summary.equity_plug_amount ?? 0) > 0 && (
                                <div className="flex items-start gap-2.5 rounded-lg border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                    <div>
                                        <strong>Automatic Opening Balance Equity Plug:</strong> Uploaded debits (
                                        {fmtEtb(Number(activeBatch.summary.total_debit ?? 0))}) and credits (
                                        {fmtEtb(Number(activeBatch.summary.total_credit ?? 0))}) differ by{' '}
                                        <strong>
                                            {fmtEtb(Number(activeBatch.summary.equity_plug_amount))}
                                        </strong>
                                        . Committing this batch will automatically post a balancing{' '}
                                        {String(activeBatch.summary.equity_plug_side)} line to{' '}
                                        <strong>{String(activeBatch.summary.equity_plug_account)}</strong> so the
                                        General Ledger stays strictly balanced.
                                    </div>
                                </div>
                            )}

                            {activeBatch.errors.length > 0 && (
                                <div className="space-y-2">
                                    <div className="flex items-center gap-2 text-sm font-semibold text-rose-600">
                                        <AlertTriangle className="size-4" />
                                        Row Validation Errors ({activeBatch.errors.length}) — Fix & Re-upload to
                                        Enable Commit
                                    </div>
                                    <div className="max-h-64 overflow-auto rounded-lg border border-rose-200 dark:border-rose-900">
                                        <table className="w-full text-left text-xs">
                                            <thead className="bg-rose-50/80 text-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                                                <tr>
                                                    <th className="px-3 py-2 font-medium">Spreadsheet Row</th>
                                                    <th className="px-3 py-2 font-medium">Column</th>
                                                    <th className="px-3 py-2 font-medium">Error Detail</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {activeBatch.errors.map((err, idx) => (
                                                    <tr key={`${err.row}-${err.field}-${idx}`}>
                                                        <td className="px-3 py-2 font-mono">Row {err.row}</td>
                                                        <td className="px-3 py-2 font-mono">{err.field}</td>
                                                        <td className="px-3 py-2 text-rose-700 dark:text-rose-300">
                                                            {err.message}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}

                            <div className="space-y-2">
                                <div className="text-xs font-medium text-slate-500">
                                    Parsed Rows Preview (showing up to 100 rows)
                                </div>
                                <div className="max-h-80 overflow-auto rounded-lg border">
                                    <table className="w-full text-left text-xs">
                                        <thead className="bg-slate-50 dark:bg-slate-900">
                                            <tr>
                                                <th className="px-3 py-2 font-medium">#</th>
                                                {previewColumns.map((col) => (
                                                    <th key={col} className="px-3 py-2 font-mono font-medium">
                                                        {col}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {activeBatch.rows.map((row, idx) => (
                                                <tr key={idx}>
                                                    <td className="px-3 py-2 font-mono text-slate-500">
                                                        {String(row.row_number ?? idx + 2)}
                                                    </td>
                                                    {previewColumns.map((col) => (
                                                        <td key={col} className="px-3 py-2">
                                                            {row[col] === null || row[col] === undefined || row[col] === ''
                                                                ? '—'
                                                                : typeof row[col] === 'boolean'
                                                                  ? row[col]
                                                                      ? 'Yes'
                                                                      : 'No'
                                                                  : String(row[col])}
                                                        </td>
                                                    ))}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            {can.manage && activeBatch.status === 'previewed' && (
                                <div className="flex flex-wrap items-center justify-end gap-2 pt-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setDiscardDialogOpen(true)}
                                        disabled={busyAction}
                                    >
                                        <Trash2 className="mr-1.5 size-4" />
                                        Discard Preview
                                    </Button>
                                    <Button
                                        type="button"
                                        onClick={() => setCommitDialogOpen(true)}
                                        disabled={busyAction || activeBatch.error_rows > 0}
                                    >
                                        <CheckCircle2 className="mr-1.5 size-4" />
                                        Commit Import to Ledger ({activeBatch.valid_rows} Rows)
                                    </Button>
                                </div>
                            )}
                        </div>
                    </FormSection>
                )}

                {/* 4. Recent Import History */}
                <FormSection
                    title="3. Recent Import Batches"
                    description="Audit trail of dry-run previews and committed legacy cutover batches."
                >
                    {recentBatches.length === 0 ? (
                        <p className="text-sm text-slate-500">
                            No legacy import batches have been uploaded yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-900">
                                    <tr>
                                        <th className="px-3 py-2.5">Batch</th>
                                        <th className="px-3 py-2.5">Dataset</th>
                                        <th className="px-3 py-2.5">File</th>
                                        <th className="px-3 py-2.5">Rows (Valid / Errors)</th>
                                        <th className="px-3 py-2.5">Status</th>
                                        <th className="px-3 py-2.5">Created By</th>
                                        <th className="px-3 py-2.5 text-right">Inspect</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {recentBatches.map((b) => (
                                        <tr key={b.id}>
                                            <td className="px-3 py-2.5 font-mono text-xs font-medium">
                                                {b.batch_number}
                                            </td>
                                            <td className="px-3 py-2.5 text-xs">
                                                {importTypes.find((t) => t.value === b.import_type)?.label ??
                                                    b.import_type}
                                            </td>
                                            <td className="px-3 py-2.5 text-xs">{b.original_filename}</td>
                                            <td className="px-3 py-2.5 text-xs">
                                                {b.total_rows} total ({b.valid_rows} valid, {b.error_rows} errors)
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <Badge
                                                    variant={
                                                        b.status === 'committed'
                                                            ? 'default'
                                                            : b.error_rows > 0
                                                              ? 'destructive'
                                                              : 'secondary'
                                                    }
                                                >
                                                    {b.status}
                                                </Badge>
                                            </td>
                                            <td className="px-3 py-2.5 text-xs text-slate-500">
                                                {b.creator_name ?? '—'}
                                            </td>
                                            <td className="px-3 py-2.5 text-right">
                                                <Button asChild variant="ghost" size="sm">
                                                    <Link href={`/finance/migration-import?batch_id=${b.id}`}>
                                                        <Eye className="mr-1 size-3.5" />
                                                        View
                                                    </Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </FormSection>
            </div>

            {/* Commit Confirmation Dialog */}
            <Dialog open={commitDialogOpen} onOpenChange={setCommitDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Commit Legacy Import Batch?</DialogTitle>
                        <DialogDescription>
                            This will atomically import {activeBatch?.valid_rows ?? 0} validated row(s) from{' '}
                            <strong>{activeBatch?.original_filename}</strong> into Finance and post any applicable
                            General Ledger entries.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setCommitDialogOpen(false)}
                            disabled={busyAction}
                        >
                            Cancel
                        </Button>
                        <Button type="button" onClick={confirmCommit} disabled={busyAction}>
                            {busyAction ? 'Committing...' : 'Confirm & Commit'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Discard Confirmation Dialog */}
            <Dialog open={discardDialogOpen} onOpenChange={setDiscardDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Discard Dry-Run Preview?</DialogTitle>
                        <DialogDescription>
                            Preview batch <strong>{activeBatch?.batch_number}</strong> has not been committed.
                            Discarding it removes the staging preview without affecting any Finance records.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDiscardDialogOpen(false)}
                            disabled={busyAction}
                        >
                            Keep Preview
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={confirmDiscard}
                            disabled={busyAction}
                        >
                            {busyAction ? 'Discarding...' : 'Discard Preview'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

FinanceMigrationImportIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
