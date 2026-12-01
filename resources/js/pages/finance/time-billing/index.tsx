import { FormEvent, useMemo, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Clock, FilePlus2, Filter, Save } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import FinanceDateInput from '@/components/finance/finance-date-input';
import { SearchableSelect } from '@/components/common/searchable-select';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/shadcn/card';
import { Checkbox } from '@/components/shadcn/checkbox';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type ProjectOption = { id: number; label: string; default_rate: number | null };
type Option = { id: number; label: string };

type UnbilledEntry = {
    id: number;
    project_id: number;
    project_label: string;
    user_id: number;
    user_name: string;
    task_title: string | null;
    entry_date: string;
    hours: number;
    hourly_rate: number;
    estimated_amount: number;
    description: string | null;
};

type PageProps = {
    unbilled: {
        entries: UnbilledEntry[];
        total_hours: number;
        total_amount: number;
    };
    filters: {
        project_id: string;
        from_date: string;
        to_date: string;
    };
    projects: ProjectOption[];
    customers: Option[];
    tax_rates: Option[];
    cost_centers: Option[];
    can: { create_invoice: boolean };
};

const fmt = (amount: number) =>
    amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function addDays(dateIso: string, days: number): string {
    const dt = new Date(`${dateIso}T00:00:00`);
    dt.setDate(dt.getDate() + days);
    return dt.toISOString().slice(0, 10);
}

export default function FinanceTimeBillingIndex() {
    const { unbilled, filters, projects, customers, tax_rates, cost_centers, can } = usePage<PageProps>().props;
    const today = new Date().toISOString().slice(0, 10);

    const [filterProjectId, setFilterProjectId] = useState(filters.project_id);
    const [fromDate, setFromDate] = useState(filters.from_date);
    const [toDate, setToDate] = useState(filters.to_date);
    const [selectedIds, setSelectedIds] = useState<number[]>(() => unbilled.entries.map((e) => e.id));

    const selectedProject = useMemo(
        () => projects.find((p) => String(p.id) === filterProjectId) ?? null,
        [projects, filterProjectId],
    );

    const rateForm = useForm({
        project_id: filterProjectId,
        hourly_rate: selectedProject?.default_rate ? String(selectedProject.default_rate) : '',
        currency: 'ETB',
    });

    const generateForm = useForm({
        customer_id: '',
        project_id: filterProjectId || (unbilled.entries[0] ? String(unbilled.entries[0].project_id) : ''),
        time_entry_ids: selectedIds,
        hourly_rate: selectedProject?.default_rate ? String(selectedProject.default_rate) : '',
        group_by: 'developer',
        tax_rate_id: '',
        cost_center_id: '',
        issue_date: today,
        due_date: addDays(today, 30),
        currency: 'ETB',
        notes: '',
    });

    const visibleEntries = unbilled.entries;

    const selectedEntries = useMemo(
        () => visibleEntries.filter((e) => selectedIds.includes(e.id)),
        [visibleEntries, selectedIds],
    );

    const selectedSummary = useMemo(() => {
        const fallbackRate = Number(generateForm.data.hourly_rate) || 0;
        let hours = 0;
        let amount = 0;
        for (const entry of selectedEntries) {
            const effRate = entry.hourly_rate > 0 ? entry.hourly_rate : fallbackRate;
            hours = Math.round((hours + entry.hours) * 100) / 100;
            amount = Math.round((amount + entry.hours * effRate) * 100) / 100;
        }
        return { hours, amount };
    }, [selectedEntries, generateForm.data.hourly_rate]);

    const distinctProjectsSelected = useMemo(
        () => Array.from(new Set(selectedEntries.map((e) => e.project_id))),
        [selectedEntries],
    );

    function applyFilter() {
        const query: Record<string, string> = {};
        if (filterProjectId) {
            query.project_id = filterProjectId;
        }
        if (fromDate) {
            query.from_date = fromDate;
        }
        if (toDate) {
            query.to_date = toDate;
        }
        router.get('/finance/time-billing', query, {
            preserveState: false,
            preserveScroll: true,
        });
    }

    function toggleEntry(id: number, checked: boolean) {
        setSelectedIds((prev) => (checked ? Array.from(new Set([...prev, id])) : prev.filter((x) => x !== id)));
    }

    function toggleAll(checked: boolean) {
        setSelectedIds(checked ? visibleEntries.map((e) => e.id) : []);
    }

    function saveProjectRate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        rateForm.transform((d) => ({ ...d, project_id: filterProjectId }));
        rateForm.post('/finance/time-billing/rates', { preserveScroll: true });
    }

    function submitGenerate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const projectIdToUse = distinctProjectsSelected.length === 1 ? String(distinctProjectsSelected[0]) : filterProjectId;
        generateForm.transform((d) => ({
            ...d,
            project_id: projectIdToUse,
            time_entry_ids: selectedIds,
        }));
        generateForm.post('/finance/time-billing/generate');
    }

    return (
        <AccessShell
            title="Project Time Billing"
            description="Convert approved, billable project timesheet entries directly into draft customer invoices."
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Unbilled Approved Hours</p>
                        <p className="mt-1 font-mono text-xl font-bold">{unbilled.total_hours.toFixed(2)} h</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Selected Hours</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{selectedSummary.hours.toFixed(2)} h</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Estimated Billable Subtotal</p>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{fmt(selectedSummary.amount)} ETB</p>
                    </CardContent>
                </Card>
            </div>

            <Card className="mb-5">
                <CardContent className="flex flex-wrap items-end gap-3 p-4">
                    <div className="min-w-[240px] flex-1">
                        <label className="mb-1 block text-xs font-semibold text-muted-foreground">Project</label>
                        <SearchableSelect
                            value={filterProjectId}
                            onChange={setFilterProjectId}
                            options={[
                                { value: '', label: 'All projects' },
                                ...projects.map((p) => ({
                                    value: String(p.id),
                                    label: p.default_rate ? `${p.label} · ${fmt(p.default_rate)} ETB/h` : p.label,
                                })),
                            ]}
                            placeholder="Filter by project..."
                            searchPlaceholder="Search projects..."
                        />
                    </div>
                    <div className="w-52">
                        <label className="mb-1 block text-xs font-semibold text-muted-foreground">From Date</label>
                        <FinanceDateInput value={fromDate} onChange={setFromDate} placeholder="From date" clearable />
                    </div>
                    <div className="w-52">
                        <label className="mb-1 block text-xs font-semibold text-muted-foreground">To Date</label>
                        <FinanceDateInput value={toDate} onChange={setToDate} placeholder="To date" clearable />
                    </div>
                    <Button type="button" onClick={applyFilter}>
                        <Filter /> Filter Entries
                    </Button>
                </CardContent>
            </Card>

            {can.create_invoice && filterProjectId && (
                <Card className="mb-5">
                    <CardContent className="p-4">
                        <form onSubmit={saveProjectRate} className="flex flex-wrap items-end gap-3">
                            <div className="min-w-[220px]">
                                <FormField
                                    label="Project Default Hourly Rate (ETB/h)"
                                    htmlFor="proj_default_rate"
                                    error={rateForm.errors.hourly_rate}
                                >
                                    <Input
                                        id="proj_default_rate"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        value={rateForm.data.hourly_rate}
                                        onChange={(e) => rateForm.setData('hourly_rate', e.target.value)}
                                        placeholder="e.g. 1500.00"
                                    />
                                </FormField>
                            </div>
                            <Button type="submit" variant="outline" disabled={rateForm.processing}>
                                <Save /> Save Project Rate
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            )}

            <div className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Clock className="size-4" /> Unbilled Approved Time Entries ({visibleEntries.length})
                        </CardTitle>
                        {visibleEntries.length > 0 && (
                            <div className="flex items-center gap-2 text-xs">
                                <Checkbox
                                    id="select_all_entries"
                                    checked={selectedIds.length === visibleEntries.length && visibleEntries.length > 0}
                                    onCheckedChange={(c) => toggleAll(c === true)}
                                />
                                <label htmlFor="select_all_entries" className="select-none">
                                    Select all
                                </label>
                            </div>
                        )}
                    </CardHeader>
                    <CardContent className="p-0">
                        {visibleEntries.length === 0 ? (
                            <p className="p-6 text-sm text-muted-foreground">
                                No unbilled approved billable time entries found for the selected filters.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-y bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                                        <tr>
                                            <th className="w-10 px-3 py-2.5"></th>
                                            <th className="px-3 py-2.5">Date</th>
                                            <th className="px-3 py-2.5">Project / Task</th>
                                            <th className="px-3 py-2.5">Engineer</th>
                                            <th className="px-3 py-2.5 text-right">Hours</th>
                                            <th className="px-3 py-2.5 text-right">Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {visibleEntries.map((entry) => (
                                            <tr key={entry.id} className="hover:bg-muted/30">
                                                <td className="px-3 py-2.5">
                                                    <Checkbox
                                                        checked={selectedIds.includes(entry.id)}
                                                        onCheckedChange={(c) => toggleEntry(entry.id, c === true)}
                                                    />
                                                </td>
                                                <td className="px-3 py-2.5 font-mono text-xs">{entry.entry_date}</td>
                                                <td className="px-3 py-2.5">
                                                    <div className="font-medium text-foreground">{entry.project_label}</div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {entry.task_title ?? entry.description ?? '—'}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2.5 text-xs">{entry.user_name}</td>
                                                <td className="px-3 py-2.5 text-right font-mono text-xs font-semibold">
                                                    {entry.hours.toFixed(2)}
                                                </td>
                                                <td className="px-3 py-2.5 text-right font-mono text-xs">
                                                    {entry.hourly_rate > 0 ? (
                                                        fmt(entry.hourly_rate)
                                                    ) : (
                                                        <Badge variant="outline">Fallback</Badge>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {can.create_invoice && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Generate Draft Invoice</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitGenerate} className="space-y-4">
                                {distinctProjectsSelected.length > 1 && (
                                    <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-xs text-amber-800">
                                        Select entries from a <strong>single project</strong> (or filter by Project above) to generate an invoice.
                                    </div>
                                )}

                                <FormField label="Customer" htmlFor="tb_customer" required error={generateForm.errors.customer_id}>
                                    <SearchableSelect
                                        id="tb_customer"
                                        value={generateForm.data.customer_id}
                                        onChange={(v) => generateForm.setData('customer_id', v)}
                                        options={customers.map((c) => ({ value: String(c.id), label: c.label }))}
                                        placeholder="Select customer..."
                                        searchPlaceholder="Search customers..."
                                        hasError={Boolean(generateForm.errors.customer_id)}
                                    />
                                </FormField>

                                <FormField
                                    label="Fallback Hourly Rate (ETB/h)"
                                    htmlFor="tb_rate"
                                    error={generateForm.errors.hourly_rate}
                                    hint="Used for entries whose project has no saved default rate."
                                >
                                    <Input
                                        id="tb_rate"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        value={generateForm.data.hourly_rate}
                                        onChange={(e) => generateForm.setData('hourly_rate', e.target.value)}
                                        placeholder="e.g. 1500.00"
                                    />
                                </FormField>

                                <FormField label="Line Item Grouping" htmlFor="tb_group">
                                    <Select value={generateForm.data.group_by} onValueChange={(v) => generateForm.setData('group_by', v)}>
                                        <SelectTrigger id="tb_group">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="developer">Group by Engineer</SelectItem>
                                            <SelectItem value="entry">One Line per Time Entry</SelectItem>
                                            <SelectItem value="summary">Single Project Summary Line</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </FormField>

                                <div className="grid grid-cols-2 gap-3">
                                    <FormField label="Issue Date" htmlFor="tb_issue" required error={generateForm.errors.issue_date}>
                                        <FinanceDateInput
                                            id="tb_issue"
                                            value={generateForm.data.issue_date}
                                            onChange={(value) => generateForm.setData('issue_date', value)}
                                            blockClosedPeriods
                                        />
                                    </FormField>
                                    <FormField label="Due Date" htmlFor="tb_due" required error={generateForm.errors.due_date}>
                                        <FinanceDateInput
                                            id="tb_due"
                                            value={generateForm.data.due_date}
                                            onChange={(value) => generateForm.setData('due_date', value)}
                                        />
                                    </FormField>
                                </div>

                                <FormField label="Tax Rate (Optional)" htmlFor="tb_tax">
                                    <SearchableSelect
                                        id="tb_tax"
                                        value={generateForm.data.tax_rate_id}
                                        onChange={(v) => generateForm.setData('tax_rate_id', v)}
                                        options={tax_rates.map((t) => ({ value: String(t.id), label: t.label }))}
                                        placeholder="No tax"
                                        searchPlaceholder="Search tax rates..."
                                        clearable
                                    />
                                </FormField>

                                <FormField label="Cost Center (Optional)" htmlFor="tb_cc">
                                    <SearchableSelect
                                        id="tb_cc"
                                        value={generateForm.data.cost_center_id}
                                        onChange={(v) => generateForm.setData('cost_center_id', v)}
                                        options={cost_centers.map((c) => ({ value: String(c.id), label: c.label }))}
                                        placeholder="None"
                                        searchPlaceholder="Search cost centers..."
                                        clearable
                                    />
                                </FormField>

                                <FormField label="Invoice Notes" htmlFor="tb_notes">
                                    <Textarea
                                        id="tb_notes"
                                        rows={2}
                                        value={generateForm.data.notes}
                                        onChange={(e) => generateForm.setData('notes', e.target.value)}
                                    />
                                </FormField>

                                {generateForm.errors.time_entry_ids && (
                                    <p className="text-xs text-destructive">{generateForm.errors.time_entry_ids}</p>
                                )}

                                <Button
                                    type="submit"
                                    className="w-full"
                                    disabled={generateForm.processing || selectedIds.length === 0 || distinctProjectsSelected.length !== 1}
                                >
                                    <FilePlus2 /> Create Draft Invoice ({selectedSummary.hours.toFixed(2)} h)
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AccessShell>
    );
}
