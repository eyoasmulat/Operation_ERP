import { router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, ListChecks, PlayCircle } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import ValidationSummary from '../../../components/ui/validation-summary';
import type { FinanceSetupStatus, SharedProps } from '../../../types';

type PageProps = {
    status: FinanceSetupStatus;
    can: { manage: boolean };
    errors?: Record<string, string>;
};

function ChecklistRow({ done, label, detail }: { done: boolean; label: string; detail?: string }) {
    return (
        <li className="flex items-start gap-3 py-2.5">
            {done ? (
                <CheckCircle2 className="mt-0.5 size-4.5 shrink-0 text-emerald-600" aria-hidden="true" />
            ) : (
                <AlertTriangle className="mt-0.5 size-4.5 shrink-0 text-amber-600" aria-hidden="true" />
            )}
            <div className="min-w-0">
                <p className={`text-sm font-medium ${done ? 'text-foreground' : 'text-amber-700'}`}>{label}</p>
                {detail && <p className="mt-0.5 text-xs text-muted-foreground">{detail}</p>}
            </div>
            <Badge variant={done ? 'secondary' : 'outline'} className="ml-auto shrink-0">
                {done ? 'Ready' : 'Pending'}
            </Badge>
        </li>
    );
}

export default function FinanceSetupIndex() {
    const { status, can, errors } = usePage<PageProps>().props;
    const flash = usePage<SharedProps>().props.flash;
    const [initializing, setInitializing] = useState(false);

    const accountsReady = status.missing_accounts.length === 0;
    const periodReady = status.has_open_period_for_today;
    const warnings = status.warnings;

    function initialize() {
        setInitializing(true);
        router.post(
            '/finance/setup/initialize',
            {},
            {
                onFinish: () => setInitializing(false),
                preserveScroll: true,
            },
        );
    }

    return (
        <AccessShell
            title="Finance Setup"
            description="Provision the foundation finance needs before invoices, bills, journals, and reports can work."
            breadcrumbs={[{ label: 'Finance' }, { label: 'Setup' }]}
        >
            <div className="space-y-6">
                {(errors && Object.keys(errors).length > 0) && <ValidationSummary errors={errors} />}
                {flash?.error && (
                    <div role="alert" className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm font-semibold text-red-800">
                        {flash.error}
                    </div>
                )}
                {flash?.warning && (
                    <div role="status" className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm font-semibold text-amber-900">
                        {flash.warning}
                    </div>
                )}
                {flash?.success && (
                    <div role="status" className="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">
                        {flash.success}
                    </div>
                )}

                <section className="rounded-xl border border-border bg-card p-5">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="flex items-center gap-2 text-base font-semibold text-foreground">
                                <ListChecks className="size-4.5 text-primary" aria-hidden="true" />
                                Setup checklist
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {status.ready
                                    ? 'All blocking requirements are met. Finance features are unlocked.'
                                    : 'Finance pages stay locked until every item below is ready.'}
                            </p>
                        </div>
                        <Badge variant={status.ready ? 'secondary' : 'outline'} className={status.ready ? 'text-emerald-700' : 'text-amber-700'}>
                            {status.ready ? 'Ready to use' : 'Setup required'}
                        </Badge>
                    </div>

                    <ul className="mt-4 divide-y divide-border">
                        <ChecklistRow
                            done={accountsReady}
                            label="System accounts in the chart of accounts"
                            detail={
                                accountsReady
                                    ? 'All configured system accounts exist.'
                                    : `Missing: ${status.missing_accounts.map((a) => `${a.name} (${a.code})`).join(', ')}`
                            }
                        />
                        <ChecklistRow
                            done={periodReady}
                            label="An open fiscal period covering today"
                            detail={
                                periodReady && status.open_period
                                    ? `Current period: ${status.open_period.name} (${status.open_period.starts_on} → ${status.open_period.ends_on})`
                                    : 'No open fiscal period covers today — create or reopen one under Fiscal Periods.'
                            }
                        />
                    </ul>
                </section>

                <section className="rounded-xl border border-border bg-card p-5">
                    <h2 className="text-base font-semibold text-foreground">Recommended</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Not blocking, but finance works best with these in place. Running setup provisions all of them.
                    </p>
                    {warnings.length === 0 ? (
                        <p className="mt-3 flex items-center gap-2 text-sm text-emerald-700">
                            <CheckCircle2 className="size-4.5" aria-hidden="true" />
                            Tax types, default tax rate, and expense categories are all configured.
                        </p>
                    ) : (
                        <ul className="mt-3 space-y-2">
                            {warnings.map((warning) => (
                                <li key={warning.key} className="flex items-start gap-2 text-sm text-amber-700">
                                    <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                    {warning.message}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <div className="flex flex-wrap items-center gap-3">
                    <Button onClick={initialize} disabled={!can.manage || initializing} className="gap-2">
                        <PlayCircle className="size-4" aria-hidden="true" />
                        {initializing ? 'Provisioning…' : status.ready ? 'Re-run setup (idempotent)' : 'Run finance setup'}
                    </Button>
                    {!can.manage && (
                        <p className="text-sm text-muted-foreground">Only users with finance settings permission can run setup.</p>
                    )}
                    {status.ready && (
                        <Button variant="outline" onClick={() => router.visit('/finance/invoices')}>
                            Go to Finance
                        </Button>
                    )}
                </div>
            </div>
        </AccessShell>
    );
}
