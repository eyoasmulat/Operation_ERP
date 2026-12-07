import { Head, Link, router, useForm, usePoll } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Download, FileSpreadsheet, FileUp, RefreshCw, UploadCloud } from 'lucide-react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import FlashMessage from '@/components/common/flash-message';
import ModuleSubnav from '@/components/common/module-subnav';
import PageHeader from '@/components/common/page-header';
import FormSection from '@/components/crm/form-section';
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
import FormField from '@/components/ui/form-field';
import Input from '@/components/ui/input';
import ValidationSummary from '@/components/ui/validation-summary';
import AppLayout from '@/layouts/app-layout';

type PreviewError = { row: number; messages: string[] };
type PreviewDuplicate = { row: number; reason: string };
type PreviewWarning = { row: number; message: string };

type ActiveBatch = {
    id: number;
    batch_number: string;
    original_filename: string;
    status: 'previewed' | 'committing' | 'committed' | 'failed';
    total_rows: number;
    valid_rows: number;
    error_rows: number;
    duplicate_rows: number;
    processed_rows: number;
    created_rows: number;
    failure_reason: string | null;
    committed_at: string | null;
    created_at: string | null;
    creator_name: string | null;
    errors: PreviewError[];
    duplicates: PreviewDuplicate[];
    warnings: PreviewWarning[];
    ignored_columns: string[];
    truncated: { errors: boolean; duplicates: boolean; warnings: boolean };
    has_error_report: boolean;
    has_skipped_report: boolean;
};

type RecentBatch = {
    id: number;
    batch_number: string;
    original_filename: string;
    status: string;
    total_rows: number;
    created_rows: number;
    committed_at: string | null;
    created_at: string | null;
    creator_name: string | null;
};

type Props = {
    activeBatch: ActiveBatch | null;
    recentBatches: RecentBatch[];
};

const statusVariant = (status: string) => {
    switch (status) {
        case 'committed':
            return 'default';
        case 'failed':
            return 'destructive';
        case 'committing':
            return 'accent';
        default:
            return 'secondary';
    }
};

export default function LeadImportIndex({ activeBatch, recentBatches }: Props) {
    const uploadForm = useForm<{ file: File | null }>({ file: null });
    // Remounting the input is what clears a chosen file after a successful preview.
    const [fileInputKey, setFileInputKey] = useState(0);
    const [commitDialogOpen, setCommitDialogOpen] = useState(false);
    const [busyAction, setBusyAction] = useState(false);

    const isCommitting = activeBatch?.status === 'committing';
    const { start, stop } = usePoll(3000, { only: ['activeBatch'] }, { autoStart: false });

    useEffect(() => {
        if (isCommitting) {
            start();
        } else {
            stop();
        }
    }, [isCommitting, start, stop]);

    function submitPreview(e: FormEvent) {
        e.preventDefault();
        uploadForm.post('/crm/leads/import/preview', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                uploadForm.setData('file', null);
                setFileInputKey((key) => key + 1);
            },
        });
    }

    function confirmCommit() {
        if (!activeBatch) {
            return;
        }
        setBusyAction(true);
        router.post(
            `/crm/leads/import/${activeBatch.id}/commit`,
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

    const percent =
        activeBatch && activeBatch.total_rows > 0
            ? Math.min(100, Math.round((activeBatch.processed_rows / activeBatch.total_rows) * 100))
            : 0;

    return (
        <>
            <Head title="Import Leads" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Leads', href: '/crm/leads' }, { label: 'Import' }]}
                title="Import Leads"
                description="Upload a CSV or XLSX file of new-person leads. Every row is validated first, duplicates are skipped with a downloadable report, and the import itself runs in the background."
                actions={
                    <Button asChild variant="outline" size="sm">
                        <a href="/crm/leads/import/template">
                            <Download className="mr-1.5 size-3.5" />
                            Download template
                        </a>
                    </Button>
                }
            />
            <ModuleSubnav module="leads" />
            <FlashMessage />

            <div className="space-y-6">
                <FormSection
                    title="1. Upload spreadsheet"
                    icon={<FileUp className="size-4" />}
                    description="Required columns: first_name and last_name, plus at least one of email or phone. Unknown columns are ignored and listed in the preview."
                >
                    <form onSubmit={submitPreview} className="space-y-5">
                        <ValidationSummary errors={uploadForm.errors} />

                        <FormField
                            label="Spreadsheet file"
                            htmlFor="lead-import-file"
                            error={uploadForm.errors.file}
                            hint="Accepted formats: .csv and .xlsx, up to 10 MB and 5,000 data rows."
                            required
                        >
                            <Input
                                key={fileInputKey}
                                id="lead-import-file"
                                type="file"
                                accept=".csv,.txt,.xlsx"
                                onChange={(e) => uploadForm.setData('file', e.target.files?.[0] ?? null)}
                                className="h-auto cursor-pointer rounded-xl border-input bg-card px-3 py-2.5 text-sm"
                            />
                        </FormField>

                        <div className="rounded-xl border border-blue-200/80 bg-blue-50/50 p-4 dark:border-blue-900/50 dark:bg-blue-950/20">
                            <p className="text-sm font-medium text-slate-900 dark:text-slate-100">
                                What the importer accepts
                            </p>
                            <ul className="mt-1.5 list-inside list-disc space-y-0.5 text-xs text-slate-600 dark:text-slate-300">
                                <li>New people only — every row creates a brand new lead (no updates to existing records).</li>
                                <li>
                                    Custom fields are matched by their key, e.g. <code className="font-mono">preferred_contact_time</code>.
                                </li>
                                <li>
                                    Source, campaign, owner and assignee are matched by <strong>name or email</strong> (never by
                                    ID). Unmatched source/campaign values are left blank with a warning; an unmatched owner falls
                                    back to you. A name shared by several users is never guessed — use that person&apos;s email.
                                </li>
                                <li>Leads are created with the current timestamp — there is no backdating column.</li>
                            </ul>
                        </div>

                        <div className="flex justify-end">
                            <Button type="submit" disabled={uploadForm.processing || !uploadForm.data.file}>
                                {uploadForm.processing ? (
                                    <>
                                        <RefreshCw className="mr-1.5 size-4 animate-spin" />
                                        Validating…
                                    </>
                                ) : (
                                    <>
                                        <UploadCloud className="mr-1.5 size-4" />
                                        Upload &amp; run preview
                                    </>
                                )}
                            </Button>
                        </div>
                    </form>
                </FormSection>

                {activeBatch && (
                    <FormSection
                        title={`${activeBatch.status === 'previewed' ? '2. Preview' : 'Import result'}: ${activeBatch.batch_number}`}
                        description={`Source file: ${activeBatch.original_filename} · staged by ${activeBatch.creator_name ?? 'unknown'}`}
                        icon={<FileSpreadsheet className="size-4" />}
                    >
                        <div className="space-y-5">
                            <div className="grid gap-3 sm:grid-cols-4">
                                <div className="rounded-lg border p-3">
                                    <div className="text-xs text-slate-500">Status</div>
                                    <div className="mt-1.5">
                                        <Badge variant={statusVariant(activeBatch.status)}>
                                            {activeBatch.status.toUpperCase()}
                                        </Badge>
                                    </div>
                                </div>
                                <div className="rounded-lg border p-3">
                                    <div className="text-xs text-slate-500">{activeBatch.status === 'committed' ? 'Leads created' : 'Ready to import'}</div>
                                    <div className="mt-1 text-lg font-bold text-foreground">
                                        {activeBatch.status === 'committed' ? activeBatch.created_rows : activeBatch.valid_rows}
                                    </div>
                                </div>
                                <div className="rounded-lg border p-3">
                                    <div className="text-xs text-slate-500">Skipped as duplicate</div>
                                    <div className="mt-1 text-lg font-bold text-foreground">{activeBatch.duplicate_rows}</div>
                                </div>
                                <div className="rounded-lg border p-3">
                                    <div className="text-xs text-slate-500">Rows with errors</div>
                                    <div className="mt-1 text-lg font-bold text-foreground">{activeBatch.error_rows}</div>
                                </div>
                            </div>

                            <div className="text-xs text-slate-500">
                                {activeBatch.total_rows} data row(s) in the file
                                {activeBatch.committed_at && <> · committed {activeBatch.committed_at}</>}
                            </div>

                            {isCommitting && (
                                <div className="space-y-2">
                                    <div className="flex items-center justify-between text-xs text-slate-500">
                                        <span>
                                            Importing row {Math.min(activeBatch.processed_rows + 1, activeBatch.total_rows)} of{' '}
                                            {activeBatch.total_rows}…
                                        </span>
                                        <span>{percent}%</span>
                                    </div>
                                    <div
                                        className="h-2 w-full overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        aria-valuenow={percent}
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                    >
                                        <div className="h-2 rounded-full bg-primary transition-all" style={{ width: `${percent}%` }} />
                                    </div>
                                </div>
                            )}

                            {activeBatch.status === 'failed' && (
                                <div role="alert" className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                                    <p className="font-semibold">The import job stopped before finishing.</p>
                                    {activeBatch.failure_reason && <p className="mt-1">{activeBatch.failure_reason}</p>}
                                    <p className="mt-1">
                                        {activeBatch.processed_rows} of {activeBatch.total_rows} row(s) were already processed. Retrying
                                        resumes from that row instead of re-importing.
                                    </p>
                                </div>
                            )}

                            {activeBatch.ignored_columns.length > 0 && (
                                <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/20 dark:text-amber-100">
                                    <p className="font-semibold">Ignored columns (not imported)</p>
                                    <div className="mt-1.5 flex flex-wrap gap-1.5">
                                        {activeBatch.ignored_columns.map((column) => (
                                            <Badge key={column} variant="secondary" className="font-mono text-[11px]" dot={false}>
                                                {column}
                                            </Badge>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {activeBatch.warnings.length > 0 && (
                                <div className="space-y-2">
                                    <div className="text-xs font-medium text-slate-500">Warnings</div>
                                    <div className="max-h-40 overflow-auto rounded-lg border">
                                        <table className="w-full text-left text-xs">
                                            <thead className="bg-slate-50 dark:bg-slate-900">
                                                <tr>
                                                    <th className="px-3 py-2 font-medium">Row</th>
                                                    <th className="px-3 py-2 font-medium">Warning</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {activeBatch.warnings.map((warning, index) => (
                                                    <tr key={`${warning.row}-${index}`}>
                                                        <td className="px-3 py-2 font-mono text-slate-500">{warning.row}</td>
                                                        <td className="px-3 py-2">{warning.message}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                    {activeBatch.truncated.warnings && (
                                        <p className="text-xs text-slate-500">Showing the first 100 warnings.</p>
                                    )}
                                </div>
                            )}

                            {activeBatch.duplicates.length > 0 && (
                                <div className="space-y-2">
                                    <div className="flex items-center gap-1.5 text-xs font-medium text-slate-500">
                                        <AlertTriangle className="size-3.5" />
                                        Duplicates that will be skipped
                                    </div>
                                    <div className="max-h-40 overflow-auto rounded-lg border">
                                        <table className="w-full text-left text-xs">
                                            <thead className="bg-slate-50 dark:bg-slate-900">
                                                <tr>
                                                    <th className="px-3 py-2 font-medium">Row</th>
                                                    <th className="px-3 py-2 font-medium">Reason</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {activeBatch.duplicates.map((duplicate, index) => (
                                                    <tr key={`${duplicate.row}-${index}`}>
                                                        <td className="px-3 py-2 font-mono text-slate-500">{duplicate.row}</td>
                                                        <td className="px-3 py-2">{duplicate.reason}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                    {activeBatch.truncated.duplicates && (
                                        <p className="text-xs text-slate-500">Showing the first 100 duplicates.</p>
                                    )}
                                </div>
                            )}

                            {activeBatch.errors.length > 0 && (
                                <div className="space-y-2">
                                    <div className="flex items-center gap-1.5 text-xs font-medium text-slate-500">
                                        <AlertTriangle className="size-3.5" />
                                        Rows with validation errors
                                    </div>
                                    <div className="max-h-40 overflow-auto rounded-lg border">
                                        <table className="w-full text-left text-xs">
                                            <thead className="bg-slate-50 dark:bg-slate-900">
                                                <tr>
                                                    <th className="px-3 py-2 font-medium">Row</th>
                                                    <th className="px-3 py-2 font-medium">Issues</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {activeBatch.errors.map((error, index) => (
                                                    <tr key={`${error.row}-${index}`}>
                                                        <td className="px-3 py-2 font-mono text-slate-500">{error.row}</td>
                                                        <td className="px-3 py-2">{error.messages.join(' ')}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                    {activeBatch.truncated.errors && (
                                        <p className="text-xs text-slate-500">Showing the first 100 errors.</p>
                                    )}
                                </div>
                            )}

                            <div className="flex flex-wrap items-center justify-end gap-2 pt-2">
                                {activeBatch.has_error_report && (
                                    <Button asChild variant="outline" size="sm">
                                        <a href={`/crm/leads/import/${activeBatch.id}/report/errors`}>
                                            <Download className="mr-1.5 size-3.5" />
                                            Errors report ({activeBatch.error_rows})
                                        </a>
                                    </Button>
                                )}
                                {activeBatch.has_skipped_report && (
                                    <Button asChild variant="outline" size="sm">
                                        <a href={`/crm/leads/import/${activeBatch.id}/report/skipped`}>
                                            <Download className="mr-1.5 size-3.5" />
                                            Skipped duplicates ({activeBatch.duplicate_rows})
                                        </a>
                                    </Button>
                                )}

                                {(activeBatch.status === 'previewed' || activeBatch.status === 'failed') && (
                                    <Button
                                        type="button"
                                        onClick={() => setCommitDialogOpen(true)}
                                        disabled={busyAction || isCommitting}
                                    >
                                        <CheckCircle2 className="mr-1.5 size-4" />
                                        {activeBatch.status === 'failed'
                                            ? `Retry import (${activeBatch.total_rows - activeBatch.processed_rows} rows left)`
                                            : `Import ${activeBatch.valid_rows} lead(s)`}
                                    </Button>
                                )}
                            </div>
                        </div>
                    </FormSection>
                )}

                <FormSection
                    title={activeBatch ? '3. Recent import batches' : '2. Recent import batches'}
                    description="Audit trail of staged and committed lead imports."
                >
                    {recentBatches.length === 0 ? (
                        <p className="text-sm text-slate-500">No lead imports have been uploaded yet.</p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-900">
                                    <tr>
                                        <th className="px-3 py-2.5">Batch</th>
                                        <th className="px-3 py-2.5">File</th>
                                        <th className="px-3 py-2.5">Rows</th>
                                        <th className="px-3 py-2.5">Created</th>
                                        <th className="px-3 py-2.5">Status</th>
                                        <th className="px-3 py-2.5">Uploaded by</th>
                                        <th className="px-3 py-2.5 text-right">Inspect</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {recentBatches.map((batch) => (
                                        <tr key={batch.id}>
                                            <td className="px-3 py-2.5 font-mono text-xs font-medium">{batch.batch_number}</td>
                                            <td className="max-w-48 truncate px-3 py-2.5 text-xs">{batch.original_filename}</td>
                                            <td className="px-3 py-2.5 text-xs">
                                                {batch.created_rows} / {batch.total_rows}
                                            </td>
                                            <td className="px-3 py-2.5 text-xs">{batch.created_at}</td>
                                            <td className="px-3 py-2.5">
                                                <Badge variant={statusVariant(batch.status)}>{batch.status.toUpperCase()}</Badge>
                                            </td>
                                            <td className="px-3 py-2.5 text-xs">{batch.creator_name ?? '—'}</td>
                                            <td className="px-3 py-2.5 text-right">
                                                <Button asChild variant="ghost" size="sm">
                                                    <Link href={`/crm/leads/import?batch_id=${batch.id}`}>Open</Link>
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

            <Dialog open={commitDialogOpen} onOpenChange={setCommitDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Start the lead import?</DialogTitle>
                        <DialogDescription>
                            {activeBatch?.valid_rows} row(s) will be validated again and created in the background. Duplicate rows are
                            skipped and listed in a downloadable report; rows that fail validation are reported the same way. This cannot
                            be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" type="button" onClick={() => setCommitDialogOpen(false)} disabled={busyAction}>
                            Cancel
                        </Button>
                        <Button type="button" onClick={confirmCommit} disabled={busyAction}>
                            {busyAction ? 'Queueing…' : 'Start import'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

LeadImportIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
