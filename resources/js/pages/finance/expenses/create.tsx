import FinanceDateInput from '@/components/finance/finance-date-input';
import { DragEvent, FormEvent, useRef, useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { FileText, Image as ImageIcon, Upload, X } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import FormPage, { FormSection } from '@/components/common/form-page';
import { SearchableSelect } from '@/components/common/searchable-select';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type Option = { id: number; label: string };
type CategoryOption = { id: number; label: string; default_account_id: number | null };

type PageProps = {
    categories: CategoryOption[];
    expense_accounts: Option[];
    unit_options: Option[];
    project_options: Option[];
    cost_centers: Option[];
};

function formatFileSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export default function FinanceExpenseCreate() {
    const { categories, expense_accounts, unit_options, project_options, cost_centers } = usePage<PageProps>().props;
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const [dragging, setDragging] = useState(false);

    const defaultCategory = categories[0];

    const form = useForm<{
        title: string;
        expense_category_id: string;
        expense_date: string;
        amount: string;
        currency: string;
        merchant: string;
        description: string;
        expense_account_id: string;
        organizational_unit_id: string;
        project_id: string;
        cost_center_id: string;
        receipt: File | null;
    }>({
        title: '',
        expense_category_id: defaultCategory ? String(defaultCategory.id) : '',
        expense_date: new Date().toISOString().slice(0, 10),
        amount: '',
        currency: 'ETB',
        merchant: '',
        description: '',
        expense_account_id: defaultCategory?.default_account_id
            ? String(defaultCategory.default_account_id)
            : expense_accounts[0]
              ? String(expense_accounts[0].id)
              : '',
        organizational_unit_id: '',
        project_id: '',
        cost_center_id: '',
        receipt: null,
    });

    function handleCategoryChange(nextCategoryId: string) {
        form.setData('expense_category_id', nextCategoryId);
        const selected = categories.find((c) => String(c.id) === nextCategoryId);
        if (selected?.default_account_id) {
            form.setData('expense_account_id', String(selected.default_account_id));
        }
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/finance/expenses', { forceFormData: true });
    }

    return (
        <AccessShell title="Submit Expense Claim" hideHeader>
            <FormPage
                breadcrumbs={[
                    { label: 'Finance', href: '/finance/expenses' },
                    { label: 'Expenses', href: '/finance/expenses' },
                    { label: 'Submit Expense' },
                ]}
                title="Submit Expense Claim"
                description="Provide expense details, attach your receipt, and tag the relevant unit, project, or cost center."
                onSubmit={submit}
                errors={form.errors as Record<string, string>}
                cancelHref="/finance/expenses"
                submitLabel="Submit for Approval"
                processing={form.processing}
            >
                <FormSection title="01 · Expense Details" description="What was purchased, when, and for how much.">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <FormField label="Title" htmlFor="exp_title" required error={form.errors.title}>
                            <Input
                                id="exp_title"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                                placeholder="e.g. Client Site Visit Transport"
                            />
                        </FormField>

                        <FormField label="Category" htmlFor="exp_category" required error={form.errors.expense_category_id}>
                            <SearchableSelect
                                id="exp_category"
                                value={form.data.expense_category_id}
                                onChange={handleCategoryChange}
                                options={categories.map((c) => ({ value: String(c.id), label: c.label }))}
                                placeholder="Select expense category..."
                                searchPlaceholder="Search categories..."
                            />
                        </FormField>

                        <FormField label="Expense Date" htmlFor="exp_date" required error={form.errors.expense_date}>
                            <FinanceDateInput
                                id="exp_date"
                                value={form.data.expense_date}
                                onChange={(value) => form.setData('expense_date', value)}
                                blockClosedPeriods
                            />
                        </FormField>

                        <div className="grid grid-cols-3 gap-3">
                            <div className="col-span-2">
                                <FormField label="Amount" htmlFor="exp_amount" required error={form.errors.amount}>
                                    <Input
                                        id="exp_amount"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        value={form.data.amount}
                                        onChange={(e) => form.setData('amount', e.target.value)}
                                    />
                                </FormField>
                            </div>
                            <FormField label="Currency" htmlFor="exp_currency" error={form.errors.currency}>
                                <Input
                                    id="exp_currency"
                                    maxLength={3}
                                    value={form.data.currency}
                                    onChange={(e) => form.setData('currency', e.target.value.toUpperCase())}
                                />
                            </FormField>
                        </div>

                        <FormField label="Merchant / Vendor" htmlFor="exp_merchant" error={form.errors.merchant}>
                            <Input
                                id="exp_merchant"
                                value={form.data.merchant}
                                onChange={(e) => form.setData('merchant', e.target.value)}
                                placeholder="e.g. Ethiopian Airlines, Ride, Office Mart"
                            />
                        </FormField>

                        <FormField
                            label="Receipt Attachment"
                            htmlFor="exp_receipt"
                            error={form.errors.receipt}
                        >
                            <input
                                ref={fileInputRef}
                                id="exp_receipt"
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png,.webp"
                                className="sr-only"
                                onChange={(e) => form.setData('receipt', e.target.files?.[0] ?? null)}
                            />

                            {form.data.receipt ? (
                                <div className="flex items-center justify-between gap-3 rounded-xl border border-border bg-muted/30 px-3.5 py-2.5">
                                    <div className="flex min-w-0 items-center gap-2.5">
                                        <div className="grid size-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary">
                                            {form.data.receipt.type.startsWith('image/') ? (
                                                <ImageIcon className="size-4" />
                                            ) : (
                                                <FileText className="size-4" />
                                            )}
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-xs font-semibold text-foreground">
                                                {form.data.receipt.name}
                                            </p>
                                            <p className="font-mono text-[11px] text-muted-foreground">
                                                {formatFileSize(form.data.receipt.size)}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-1.5">
                                        <button
                                            type="button"
                                            onClick={() => fileInputRef.current?.click()}
                                            className="rounded-md border border-input bg-card px-2.5 py-1 text-[11px] font-semibold text-foreground transition-colors hover:bg-muted"
                                        >
                                            Change
                                        </button>
                                        <button
                                            type="button"
                                            aria-label="Remove receipt"
                                            onClick={() => {
                                                form.setData('receipt', null);
                                                if (fileInputRef.current) {
                                                    fileInputRef.current.value = '';
                                                }
                                            }}
                                            className="inline-grid size-7 place-items-center rounded-md border border-input bg-card text-muted-foreground transition-colors hover:bg-rose-50 hover:text-rose-600"
                                        >
                                            <X className="size-3.5" />
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <label
                                    htmlFor="exp_receipt"
                                    onDragOver={(e: DragEvent<HTMLLabelElement>) => {
                                        e.preventDefault();
                                        setDragging(true);
                                    }}
                                    onDragLeave={() => setDragging(false)}
                                    onDrop={(e: DragEvent<HTMLLabelElement>) => {
                                        e.preventDefault();
                                        setDragging(false);
                                        const dropped = e.dataTransfer.files?.[0];
                                        if (dropped) {
                                            form.setData('receipt', dropped);
                                        }
                                    }}
                                    className={`flex cursor-pointer items-center gap-3 rounded-xl border border-dashed px-4 py-3 transition-colors ${
                                        dragging
                                            ? 'border-primary bg-primary/5'
                                            : form.errors.receipt
                                              ? 'border-destructive/60 bg-destructive/5'
                                              : 'border-border bg-muted/20 hover:border-primary/50 hover:bg-primary/5'
                                    }`}
                                >
                                    <div className="grid size-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary">
                                        <Upload className="size-4" />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-xs font-semibold text-foreground">
                                            Click to upload receipt or drag &amp; drop
                                        </p>
                                        <p className="mt-0.5 text-[11px] text-muted-foreground">
                                            PDF, JPG, PNG, or WEBP up to 5 MB
                                        </p>
                                    </div>
                                </label>
                            )}
                        </FormField>
                    </div>

                    <div className="mt-4">
                        <FormField label="Description / Business Purpose" htmlFor="exp_desc" error={form.errors.description}>
                            <Textarea
                                id="exp_desc"
                                rows={3}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                placeholder="Explain the business purpose of this expense..."
                            />
                        </FormField>
                    </div>
                </FormSection>

                <FormSection title="02 · Accounting & Cost Allocation" description="Tag the expense account and optional cost center, unit, or project.">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <FormField label="Expense Account" htmlFor="exp_account" error={form.errors.expense_account_id}>
                            <SearchableSelect
                                id="exp_account"
                                value={form.data.expense_account_id}
                                onChange={(value) => form.setData('expense_account_id', value)}
                                options={expense_accounts.map((a) => ({ value: String(a.id), label: a.label }))}
                                placeholder="Default Operating Expenses (5000)"
                                searchPlaceholder="Search expense accounts..."
                                clearable
                            />
                        </FormField>

                        <FormField label="Cost Center (optional)" htmlFor="exp_cc" error={form.errors.cost_center_id}>
                            <SearchableSelect
                                id="exp_cc"
                                value={form.data.cost_center_id}
                                onChange={(value) => form.setData('cost_center_id', value)}
                                options={cost_centers.map((c) => ({ value: String(c.id), label: c.label }))}
                                placeholder="None"
                                searchPlaceholder="Search cost centers..."
                                clearable
                            />
                        </FormField>

                        <FormField label="Organizational Unit (optional)" htmlFor="exp_unit" error={form.errors.organizational_unit_id}>
                            <SearchableSelect
                                id="exp_unit"
                                value={form.data.organizational_unit_id}
                                onChange={(value) => form.setData('organizational_unit_id', value)}
                                options={unit_options.map((u) => ({ value: String(u.id), label: u.label }))}
                                placeholder="Default (your primary unit)"
                                searchPlaceholder="Search units..."
                                clearable
                            />
                        </FormField>

                        <FormField label="Project (optional)" htmlFor="exp_project" error={form.errors.project_id}>
                            <SearchableSelect
                                id="exp_project"
                                value={form.data.project_id}
                                onChange={(value) => form.setData('project_id', value)}
                                options={project_options.map((p) => ({ value: String(p.id), label: p.label }))}
                                placeholder="None"
                                searchPlaceholder="Search projects..."
                                clearable
                            />
                        </FormField>
                    </div>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
