import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, History, Landmark, Pencil, Plus, Power, PowerOff, Scale } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import FinanceDateInput from '@/components/finance/finance-date-input';
import { SearchableSelect } from '@/components/common/searchable-select';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/shadcn/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type ReconciliationSummary = {
    id: number;
    reconciliation_number: string;
    statement_date: string;
    statement_ending_balance: number;
    difference: number;
    status: string;
};

type BankAccountRow = {
    id: number;
    account_code: string;
    name: string;
    bank_name: string;
    account_number: string | null;
    branch: string | null;
    gl_account_id: number;
    gl_account_label: string;
    currency: string;
    opening_balance: number;
    book_balance: number;
    is_active: boolean;
    notes: string;
    last_reconciled_date: string | null;
    last_reconciled_balance: number | null;
    has_completed_reconciliation: boolean;
    in_progress_reconciliation_id: number | null;
    recent_reconciliations: ReconciliationSummary[];
};

type PageProps = {
    bank_accounts: BankAccountRow[];
    gl_accounts: { id: number; label: string }[];
    can: { manage: boolean };
};

const fmt = (amount: number, currency: string) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export default function FinanceBankAccountsIndex() {
    const { bank_accounts, gl_accounts, can } = usePage<PageProps>().props;

    const [accountModalOpen, setAccountModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [editingLocked, setEditingLocked] = useState(false);
    const [reconcileTarget, setReconcileTarget] = useState<BankAccountRow | null>(null);

    const accountForm = useForm({
        account_code: '',
        name: '',
        bank_name: '',
        account_number: '',
        branch: '',
        gl_account_id: gl_accounts[0] ? String(gl_accounts[0].id) : '',
        currency: 'ETB',
        opening_balance: '0',
        notes: '',
    });

    const reconcileForm = useForm({
        statement_date: new Date().toISOString().slice(0, 10),
        statement_ending_balance: '',
        notes: '',
    });

    function openCreate() {
        setEditingId(null);
        setEditingLocked(false);
        accountForm.reset();
        accountForm.setData('gl_account_id', gl_accounts[0] ? String(gl_accounts[0].id) : '');
        accountForm.clearErrors();
        setAccountModalOpen(true);
    }

    function openEdit(row: BankAccountRow) {
        setEditingId(row.id);
        setEditingLocked(row.has_completed_reconciliation);
        accountForm.clearErrors();
        accountForm.setData({
            account_code: row.account_code,
            name: row.name,
            bank_name: row.bank_name,
            account_number: row.account_number ?? '',
            branch: row.branch ?? '',
            gl_account_id: String(row.gl_account_id),
            currency: row.currency,
            opening_balance: String(row.opening_balance),
            notes: row.notes ?? '',
        });
        setAccountModalOpen(true);
    }

    function submitAccount(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setAccountModalOpen(false);
                accountForm.reset();
            },
        };
        if (editingId !== null) {
            accountForm.put(`/finance/bank-accounts/${editingId}`, options);
        } else {
            accountForm.post('/finance/bank-accounts', options);
        }
    }

    function submitStartReconciliation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!reconcileTarget) {
            return;
        }
        reconcileForm.post(`/finance/bank-accounts/${reconcileTarget.id}/reconcile`, {
            onSuccess: () => {
                setReconcileTarget(null);
                reconcileForm.reset();
            },
        });
    }

    const totalCashBook = bank_accounts
        .filter((b) => b.is_active)
        .reduce((acc, b) => Math.round((acc + b.book_balance) * 100) / 100, 0);

    return (
        <AccessShell
            title="Bank Accounts & Reconciliation"
            description="Link physical bank accounts (CBE, Awash, Telebirr, Petty Cash) to GL asset accounts and reconcile statements."
            actions={
                can.manage && (
                    <Button type="button" onClick={openCreate}>
                        <Plus /> Add Bank Account
                    </Button>
                )
            }
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Active Bank Accounts</p>
                        <p className="mt-1 font-mono text-xl font-bold">{bank_accounts.filter((b) => b.is_active).length}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Combined Book Balance</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{fmt(totalCashBook, 'ETB')}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">In-Progress Reconciliations</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-700">
                            {bank_accounts.filter((b) => b.in_progress_reconciliation_id !== null).length}
                        </p>
                    </CardContent>
                </Card>
            </div>

            {bank_accounts.length === 0 ? (
                <Card>
                    <CardContent className="p-8 text-center text-sm text-muted-foreground">
                        No bank accounts configured yet. Add your primary operating bank account (e.g. CBE) to start reconciling statements.
                    </CardContent>
                </Card>
            ) : (
                <div className="grid gap-4 lg:grid-cols-2">
                    {bank_accounts.map((acct) => (
                        <Card key={acct.id}>
                            <CardHeader className="flex flex-row items-start justify-between gap-3 space-y-0">
                                <div>
                                    <div className="flex items-center gap-2">
                                        <Landmark className="size-4 text-primary" />
                                        <CardTitle className="text-base">{acct.name}</CardTitle>
                                        <Badge variant={acct.is_active ? 'default' : 'secondary'}>
                                            {acct.is_active ? 'Active' : 'Inactive'}
                                        </Badge>
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        <span className="font-mono font-semibold">{acct.account_code}</span> · {acct.bank_name}
                                        {acct.account_number ? ` · Acct # ${acct.account_number}` : ''}
                                    </p>
                                    <p className="mt-0.5 font-mono text-[11px] text-muted-foreground">GL: {acct.gl_account_label}</p>
                                </div>
                                <div className="text-right">
                                    <p className="text-[11px] font-bold uppercase text-muted-foreground">Book Balance</p>
                                    <p className="font-mono text-lg font-bold text-foreground">{fmt(acct.book_balance, acct.currency)}</p>
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-muted/40 px-3 py-2 text-xs">
                                    <div>
                                        {acct.last_reconciled_date ? (
                                            <span className="flex items-center gap-1.5 text-emerald-700">
                                                <CheckCircle2 className="size-3.5" />
                                                Last reconciled {acct.last_reconciled_date} ({fmt(acct.last_reconciled_balance ?? 0, acct.currency)})
                                            </span>
                                        ) : (
                                            <span className="text-muted-foreground">Never reconciled yet</span>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {acct.in_progress_reconciliation_id && (
                                            <Button size="sm" variant="default" asChild>
                                                <Link href={`/finance/reconciliations/${acct.in_progress_reconciliation_id}`}>
                                                    <Scale className="size-3.5" /> Resume Reconciliation
                                                </Link>
                                            </Button>
                                        )}
                                        {can.manage && !acct.in_progress_reconciliation_id && acct.is_active && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    reconcileForm.setData({
                                                        statement_date: new Date().toISOString().slice(0, 10),
                                                        statement_ending_balance: String(acct.book_balance),
                                                        notes: '',
                                                    });
                                                    setReconcileTarget(acct);
                                                }}
                                            >
                                                <Scale className="size-3.5" /> Reconcile
                                            </Button>
                                        )}
                                        <Button size="sm" variant="outline" asChild>
                                            <Link href={`/finance/bank-accounts/${acct.id}/history`}>
                                                <History className="size-3.5" /> History
                                            </Link>
                                        </Button>
                                        {can.manage && (
                                            <>
                                                <Button size="icon" variant="ghost" title="Edit bank account" onClick={() => openEdit(acct)}>
                                                    <Pencil className="size-4" />
                                                </Button>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    title={acct.is_active ? 'Deactivate' : 'Activate'}
                                                    onClick={() =>
                                                        router.post(
                                                            `/finance/bank-accounts/${acct.id}/${acct.is_active ? 'deactivate' : 'activate'}`,
                                                            {},
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                >
                                                    {acct.is_active ? (
                                                        <PowerOff className="size-4 text-destructive" />
                                                    ) : (
                                                        <Power className="size-4 text-emerald-600" />
                                                    )}
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                </div>

                                {acct.recent_reconciliations.length > 0 && (
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between">
                                            <p className="text-[11px] font-bold uppercase text-muted-foreground">Recent Reconciliations</p>
                                            <Link
                                                href={`/finance/bank-accounts/${acct.id}/history`}
                                                className="text-xs font-medium text-primary hover:underline"
                                            >
                                                View full history →
                                            </Link>
                                        </div>
                                        <div className="divide-y rounded-lg border text-xs">
                                            {acct.recent_reconciliations.map((rec) => (
                                                <div key={rec.id} className="flex items-center justify-between px-3 py-2">
                                                    <div className="flex items-center gap-2">
                                                        <Link
                                                            href={`/finance/reconciliations/${rec.id}`}
                                                            className="font-mono font-semibold text-primary hover:underline"
                                                        >
                                                            {rec.reconciliation_number}
                                                        </Link>
                                                        <span className="font-mono text-muted-foreground">{rec.statement_date}</span>
                                                    </div>
                                                    <div className="flex items-center gap-2">
                                                        <span className="font-mono">{fmt(rec.statement_ending_balance, acct.currency)}</span>
                                                        <Badge variant={rec.status === 'completed' ? 'default' : 'secondary'}>
                                                            {rec.status === 'completed' ? 'Completed' : 'In Progress'}
                                                        </Badge>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>
            )}

            <Dialog open={accountModalOpen} onOpenChange={setAccountModalOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{editingId !== null ? 'Edit Bank Account' : 'Add Bank Account'}</DialogTitle>
                        <DialogDescription>Link this bank or mobile money account to a Cash/Bank GL account.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitAccount} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <FormField label="Code" htmlFor="bnk_code" required error={accountForm.errors.account_code}>
                                <Input
                                    id="bnk_code"
                                    value={accountForm.data.account_code}
                                    onChange={(e) => accountForm.setData('account_code', e.target.value.toUpperCase())}
                                    placeholder="BNK-CBE-01"
                                />
                            </FormField>
                            <div className="sm:col-span-2">
                                <FormField label="Account Name" htmlFor="bnk_name" required error={accountForm.errors.name}>
                                    <Input
                                        id="bnk_name"
                                        value={accountForm.data.name}
                                        onChange={(e) => accountForm.setData('name', e.target.value)}
                                        placeholder="CBE Main Operating Account"
                                    />
                                </FormField>
                            </div>
                        </div>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField label="Bank / Institution" htmlFor="bnk_inst" required error={accountForm.errors.bank_name}>
                                <Input
                                    id="bnk_inst"
                                    value={accountForm.data.bank_name}
                                    onChange={(e) => accountForm.setData('bank_name', e.target.value)}
                                    placeholder="Commercial Bank of Ethiopia"
                                />
                            </FormField>
                            <FormField label="Bank Account Number" htmlFor="bnk_num" error={accountForm.errors.account_number}>
                                <Input
                                    id="bnk_num"
                                    value={accountForm.data.account_number}
                                    onChange={(e) => accountForm.setData('account_number', e.target.value)}
                                    placeholder="1000XXXXXXXXX"
                                />
                            </FormField>
                        </div>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField
                                label="Linked GL Account"
                                htmlFor="bnk_gl"
                                required
                                error={accountForm.errors.gl_account_id}
                                hint={editingLocked ? 'Locked after a completed reconciliation.' : undefined}
                            >
                                <SearchableSelect
                                    id="bnk_gl"
                                    disabled={editingLocked}
                                    value={accountForm.data.gl_account_id}
                                    onChange={(v) => accountForm.setData('gl_account_id', v)}
                                    options={gl_accounts.map((a) => ({ value: String(a.id), label: a.label }))}
                                    placeholder="Select Cash/Bank GL account..."
                                    searchPlaceholder="Search asset accounts..."
                                    hasError={Boolean(accountForm.errors.gl_account_id)}
                                />
                            </FormField>
                            <FormField
                                label="Opening Balance"
                                htmlFor="bnk_open"
                                error={accountForm.errors.opening_balance}
                                hint={editingLocked ? 'Locked once a reconciliation is completed.' : undefined}
                            >
                                <Input
                                    id="bnk_open"
                                    type="number"
                                    step="0.01"
                                    disabled={editingLocked}
                                    value={accountForm.data.opening_balance}
                                    onChange={(e) => accountForm.setData('opening_balance', e.target.value)}
                                />
                            </FormField>
                        </div>
                        <FormField label="Branch" htmlFor="bnk_branch" error={accountForm.errors.branch}>
                            <Input
                                id="bnk_branch"
                                value={accountForm.data.branch}
                                onChange={(e) => accountForm.setData('branch', e.target.value)}
                                placeholder="Bole Main Branch"
                            />
                        </FormField>
                        <FormField label="Notes" htmlFor="bnk_notes" error={accountForm.errors.notes}>
                            <Textarea
                                id="bnk_notes"
                                rows={2}
                                value={accountForm.data.notes}
                                onChange={(e) => accountForm.setData('notes', e.target.value)}
                            />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setAccountModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={accountForm.processing}>
                                {editingId !== null ? 'Save Changes' : 'Create Bank Account'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={reconcileTarget !== null} onOpenChange={(open) => !open && setReconcileTarget(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Start Bank Reconciliation</DialogTitle>
                        <DialogDescription>
                            Enter the closing date and ending balance from your {reconcileTarget?.bank_name} statement.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitStartReconciliation} className="space-y-4">
                        <FormField label="Statement Date" htmlFor="rec_date" required error={reconcileForm.errors.statement_date}>
                            <FinanceDateInput
                                id="rec_date"
                                value={reconcileForm.data.statement_date}
                                onChange={(value) => reconcileForm.setData('statement_date', value)}
                            />
                        </FormField>
                        <FormField
                            label="Statement Ending Balance"
                            htmlFor="rec_bal"
                            required
                            error={reconcileForm.errors.statement_ending_balance}
                        >
                            <Input
                                id="rec_bal"
                                type="number"
                                step="0.01"
                                value={reconcileForm.data.statement_ending_balance}
                                onChange={(e) => reconcileForm.setData('statement_ending_balance', e.target.value)}
                            />
                        </FormField>
                        <FormField label="Notes" htmlFor="rec_notes" error={reconcileForm.errors.notes}>
                            <Textarea
                                id="rec_notes"
                                rows={2}
                                value={reconcileForm.data.notes}
                                onChange={(e) => reconcileForm.setData('notes', e.target.value)}
                            />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setReconcileTarget(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={reconcileForm.processing}>
                                Start Reconciliation
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
