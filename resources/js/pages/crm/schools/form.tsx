import { Head, useForm, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { type FormEvent, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import Textarea from '../../../components/ui/textarea';
import AppLayout from '../../../layouts/app-layout';

type BranchFormRow = {
    name: string;
    address: string;
    contact_name: string;
    contact_phone: string;
    student_count: string | number;
    grade_from: string;
    grade_to: string;
    is_main: boolean;
};

type SchoolData = {
    id: number;
    number: string;
    code: string | null;
    name: string;
    school_type_id: number | null;
    lead_source_id: number | null;
    organizational_unit_id: number | null;
    project_id: number | null;
    contact_name: string | null;
    contact_email: string | null;
    contact_phone: string | null;
    address: string | null;
    bank_manager_name: string | null;
    bank_manager_phone: string | null;
    bank_manager_branch_name: string | null;
    district_name: string | null;
    district_manager_name: string | null;
    district_manager_phone: string | null;
    total_student_count: number;
    grade_from: string | null;
    grade_to: string | null;
    sales_owner_id: number | null;
    implementation_owner_id: number | null;
    status: string;
    notes: string | null;
    branches?: BranchFormRow[];
};

type Props = {
    mode: 'create' | 'edit';
    school: SchoolData | null;
    schoolTypes: { id: number; name?: string; label?: string }[];
    leadSources: { id: number; name: string }[];
    users: { id: number; name: string; email?: string }[];
    organizationalUnits: { id: number; name: string; code?: string }[];
    projects: { id: number; name: string; project_number?: string }[];
    statuses: { key: string; label: string }[];
};

export default function SchoolFormPage() {
    const {
        mode,
        school,
        schoolTypes = [],
        leadSources = [],
        users = [],
        organizationalUnits = [],
        projects = [],
        statuses = [],
    } = usePage<Props>().props;

    const isEdit = mode === 'edit' && school !== null;

    const form = useForm({
        name: school?.name ?? '',
        code: school?.code ?? '',
        school_type_id: school?.school_type_id ? String(school.school_type_id) : '',
        lead_source_id: school?.lead_source_id ? String(school.lead_source_id) : '',
        organizational_unit_id: school?.organizational_unit_id ? String(school.organizational_unit_id) : '',
        project_id: school?.project_id ? String(school.project_id) : '',
        contact_name: school?.contact_name ?? '',
        contact_email: school?.contact_email ?? '',
        contact_phone: school?.contact_phone ?? '',
        address: school?.address ?? '',
        bank_manager_name: school?.bank_manager_name ?? '',
        bank_manager_phone: school?.bank_manager_phone ?? '',
        bank_manager_branch_name: school?.bank_manager_branch_name ?? '',
        district_name: school?.district_name ?? '',
        district_manager_name: school?.district_manager_name ?? '',
        district_manager_phone: school?.district_manager_phone ?? '',
        total_student_count: school?.total_student_count ?? 0,
        grade_from: school?.grade_from ?? '',
        grade_to: school?.grade_to ?? '',
        sales_owner_id: school?.sales_owner_id ? String(school.sales_owner_id) : '',
        implementation_owner_id: school?.implementation_owner_id ? String(school.implementation_owner_id) : '',
        status: school?.status ?? 'onboarding',
        notes: school?.notes ?? '',
        branches: (school?.branches ?? []).map((b) => ({
            name: b.name ?? '',
            address: b.address ?? '',
            contact_name: b.contact_name ?? '',
            contact_phone: b.contact_phone ?? '',
            student_count: b.student_count ?? 0,
            grade_from: b.grade_from ?? '',
            grade_to: b.grade_to ?? '',
            is_main: Boolean(b.is_main),
        })),
    });

    function addBranchRow() {
        form.setData('branches', [
            ...form.data.branches,
            {
                name: form.data.branches.length === 0 ? 'Main Campus' : '',
                address: form.data.address,
                contact_name: form.data.contact_name,
                contact_phone: form.data.contact_phone,
                student_count: 0,
                grade_from: form.data.grade_from,
                grade_to: form.data.grade_to,
                is_main: form.data.branches.length === 0,
            },
        ]);
    }

    function updateBranchRow(index: number, field: keyof BranchFormRow, value: string | number | boolean) {
        const next = [...form.data.branches];
        next[index] = { ...next[index], [field]: value };
        form.setData('branches', next);
    }

    function removeBranchRow(index: number) {
        form.setData(
            'branches',
            form.data.branches.filter((_, i) => i !== index),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        if (isEdit && school) {
            form.put(`/crm/schools/${school.id}`);
        } else {
            form.post('/crm/schools');
        }
    }

    const errors = form.errors as Record<string, string | undefined>;

    return (
        <>
            <Head title={isEdit ? `Edit ${school.name}` : 'New School · CRM'} />
            <PageHeader
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/leads' },
                    { label: 'Schools', href: '/crm/schools' },
                    { label: isEdit ? `Edit ${school.name}` : 'New School' },
                ]}
                title={isEdit ? `Edit ${school.name}` : 'Register New School'}
                description="Register a school for onboarding, sync its CRM Organization, Contact, and Customer record, and initialize the 8-stage implementation checklist."
                actions={
                    <ButtonLink href={isEdit && school ? `/crm/schools/${school.id}` : '/crm/schools'} variant="outline">
                        Cancel
                    </ButtonLink>
                }
            />
            <ModuleSubnav module="schools" className="flex lg:flex" />
            <FlashMessage />

            <form onSubmit={submit} className="space-y-6">
                {/* Card 1: School Identity & Primary Contact */}
                <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                    <header className="border-b border-border bg-(--ait-card-header-well) px-6 py-4">
                        <h2 className="text-sm font-bold text-foreground">1. School Identity & Primary Contact</h2>
                        <p className="text-xs text-muted-foreground">
                            Automatically creates and syncs the corresponding CRM Organization, Contact, and Customer account.
                        </p>
                    </header>
                    <div className="grid gap-4 p-6 md:grid-cols-2 lg:grid-cols-3">
                        <FormField label="School Name" htmlFor="name" error={errors.name} required>
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder="e.g. Hope College / Olive Academy"
                                hasError={!!errors.name}
                            />
                        </FormField>

                        <FormField label="School Code" htmlFor="code" error={errors.code}>
                            <Input
                                id="code"
                                value={form.data.code}
                                onChange={(e) => form.setData('code', e.target.value)}
                                placeholder="e.g. HOPE-001"
                                hasError={!!errors.code}
                            />
                        </FormField>

                        <FormField label="School Type" htmlFor="school_type_id" error={errors.school_type_id}>
                            <Select
                                id="school_type_id"
                                value={form.data.school_type_id}
                                onChange={(e) => form.setData('school_type_id', e.target.value)}
                                hasError={!!errors.school_type_id}
                            >
                                <option value="">Select school type</option>
                                {schoolTypes.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.label ?? t.name}
                                    </option>
                                ))}
                            </Select>
                        </FormField>

                        <FormField label="Lead Source" htmlFor="lead_source_id" error={errors.lead_source_id}>
                            <Select
                                id="lead_source_id"
                                value={form.data.lead_source_id}
                                onChange={(e) => form.setData('lead_source_id', e.target.value)}
                                hasError={!!errors.lead_source_id}
                            >
                                <option value="">Select lead source</option>
                                {leadSources.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </Select>
                        </FormField>

                        <FormField label="Primary Contact Name" htmlFor="contact_name" error={errors.contact_name}>
                            <Input
                                id="contact_name"
                                value={form.data.contact_name}
                                onChange={(e) => form.setData('contact_name', e.target.value)}
                                placeholder="Principal or Administrator name"
                                hasError={!!errors.contact_name}
                            />
                        </FormField>

                        <FormField label="Contact Email" htmlFor="contact_email" error={errors.contact_email}>
                            <Input
                                id="contact_email"
                                type="email"
                                value={form.data.contact_email}
                                onChange={(e) => form.setData('contact_email', e.target.value)}
                                placeholder="admin@school.edu.et"
                                hasError={!!errors.contact_email}
                            />
                        </FormField>

                        <FormField label="Contact Phone" htmlFor="contact_phone" error={errors.contact_phone}>
                            <Input
                                id="contact_phone"
                                value={form.data.contact_phone}
                                onChange={(e) => form.setData('contact_phone', e.target.value)}
                                placeholder="+251 9..."
                                hasError={!!errors.contact_phone}
                            />
                        </FormField>

                        <FormField label="Estimated Total Students" htmlFor="total_student_count" error={errors.total_student_count}>
                            <Input
                                id="total_student_count"
                                type="number"
                                min={0}
                                value={String(form.data.total_student_count)}
                                onChange={(e) => form.setData('total_student_count', Number(e.target.value || 0))}
                                hasError={!!errors.total_student_count}
                            />
                        </FormField>

                        <div className="grid grid-cols-2 gap-3">
                            <FormField label="Grades From" htmlFor="grade_from" error={errors.grade_from}>
                                <Input
                                    id="grade_from"
                                    value={form.data.grade_from}
                                    onChange={(e) => form.setData('grade_from', e.target.value)}
                                    placeholder="KG / Grade 1"
                                />
                            </FormField>
                            <FormField label="Grades To" htmlFor="grade_to" error={errors.grade_to}>
                                <Input
                                    id="grade_to"
                                    value={form.data.grade_to}
                                    onChange={(e) => form.setData('grade_to', e.target.value)}
                                    placeholder="Grade 12"
                                />
                            </FormField>
                        </div>

                        <div className="md:col-span-2 lg:col-span-3">
                            <FormField label="School Address" htmlFor="address" error={errors.address}>
                                <Input
                                    id="address"
                                    value={form.data.address}
                                    onChange={(e) => form.setData('address', e.target.value)}
                                    placeholder="Sub-city, Woreda, Street address"
                                />
                            </FormField>
                        </div>
                    </div>
                </section>

                {/* Card 2: Bank Branch & District Partner Details */}
                <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                    <header className="border-b border-border bg-(--ait-card-header-well) px-6 py-4">
                        <h2 className="text-sm font-bold text-foreground">2. Bank Branch & District Partner Hierarchy</h2>
                        <p className="text-xs text-muted-foreground">
                            Partner bank branch manager and district manager coordinating school fee collection and merchant onboarding.
                        </p>
                    </header>
                    <div className="grid gap-4 p-6 md:grid-cols-2 lg:grid-cols-3">
                        <FormField label="Bank Manager Branch Name" htmlFor="bank_manager_branch_name" error={errors.bank_manager_branch_name}>
                            <Input
                                id="bank_manager_branch_name"
                                value={form.data.bank_manager_branch_name}
                                onChange={(e) => form.setData('bank_manager_branch_name', e.target.value)}
                                placeholder="e.g. Bole Medhanialem Branch"
                            />
                        </FormField>

                        <FormField label="Bank Manager Name" htmlFor="bank_manager_name" error={errors.bank_manager_name}>
                            <Input
                                id="bank_manager_name"
                                value={form.data.bank_manager_name}
                                onChange={(e) => form.setData('bank_manager_name', e.target.value)}
                                placeholder="Branch Manager full name"
                            />
                        </FormField>

                        <FormField label="Bank Manager Phone" htmlFor="bank_manager_phone" error={errors.bank_manager_phone}>
                            <Input
                                id="bank_manager_phone"
                                value={form.data.bank_manager_phone}
                                onChange={(e) => form.setData('bank_manager_phone', e.target.value)}
                                placeholder="+251 9..."
                            />
                        </FormField>

                        <FormField label="District Name" htmlFor="district_name" error={errors.district_name}>
                            <Input
                                id="district_name"
                                value={form.data.district_name}
                                onChange={(e) => form.setData('district_name', e.target.value)}
                                placeholder="e.g. East Addis District"
                            />
                        </FormField>

                        <FormField label="District Manager Name" htmlFor="district_manager_name" error={errors.district_manager_name}>
                            <Input
                                id="district_manager_name"
                                value={form.data.district_manager_name}
                                onChange={(e) => form.setData('district_manager_name', e.target.value)}
                                placeholder="District Manager full name"
                            />
                        </FormField>

                        <FormField label="District Manager Phone" htmlFor="district_manager_phone" error={errors.district_manager_phone}>
                            <Input
                                id="district_manager_phone"
                                value={form.data.district_manager_phone}
                                onChange={(e) => form.setData('district_manager_phone', e.target.value)}
                                placeholder="+251 9..."
                            />
                        </FormField>
                    </div>
                </section>

                {/* Card 3: Ownership, ERP Scope & Campuses */}
                <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                    <header className="border-b border-border bg-(--ait-card-header-well) px-6 py-4">
                        <h2 className="text-sm font-bold text-foreground">3. Ownership, ERP Scope & Multi-Campus Branches</h2>
                        <p className="text-xs text-muted-foreground">
                            Assign sales & implementation owners and link to an ERP Organizational Unit or Project so assigned checklist tasks flow into Tasks & Weekly Plans.
                        </p>
                    </header>
                    <div className="space-y-6 p-6">
                        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                            <FormField label="Sales Owner" htmlFor="sales_owner_id" error={errors.sales_owner_id}>
                                <Select
                                    id="sales_owner_id"
                                    value={form.data.sales_owner_id}
                                    onChange={(e) => form.setData('sales_owner_id', e.target.value)}
                                >
                                    <option value="">Default to me</option>
                                    {users.map((u) => (
                                        <option key={u.id} value={u.id}>
                                            {u.name}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>

                            <FormField label="Implementation Owner" htmlFor="implementation_owner_id" error={errors.implementation_owner_id}>
                                <Select
                                    id="implementation_owner_id"
                                    value={form.data.implementation_owner_id}
                                    onChange={(e) => form.setData('implementation_owner_id', e.target.value)}
                                >
                                    <option value="">Unassigned</option>
                                    {users.map((u) => (
                                        <option key={u.id} value={u.id}>
                                            {u.name}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>

                            <FormField label="Organizational Unit (ERP Scope)" htmlFor="organizational_unit_id" error={errors.organizational_unit_id}>
                                <Select
                                    id="organizational_unit_id"
                                    value={form.data.organizational_unit_id}
                                    onChange={(e) => form.setData('organizational_unit_id', e.target.value)}
                                >
                                    <option value="">Auto-resolve from owner</option>
                                    {organizationalUnits.map((unit) => (
                                        <option key={unit.id} value={unit.id}>
                                            {unit.name}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>

                            <FormField label="Linked Project (Optional)" htmlFor="project_id" error={errors.project_id}>
                                <Select
                                    id="project_id"
                                    value={form.data.project_id}
                                    onChange={(e) => form.setData('project_id', e.target.value)}
                                >
                                    <option value="">None</option>
                                    {projects.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.project_number ? `${p.project_number} — ${p.name}` : p.name}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                        </div>

                        {isEdit && (
                            <div className="max-w-xs">
                                <FormField label="School Lifecycle Status" htmlFor="status" error={errors.status}>
                                    <Select id="status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                                        {statuses.map((s) => (
                                            <option key={s.key} value={s.key}>
                                                {s.label}
                                            </option>
                                        ))}
                                    </Select>
                                </FormField>
                            </div>
                        )}

                        <FormField label="Internal Onboarding Notes" htmlFor="notes" error={errors.notes}>
                            <Textarea
                                id="notes"
                                value={form.data.notes}
                                onChange={(e) => form.setData('notes', e.target.value)}
                                rows={3}
                                placeholder="Key commercial terms, special fee structure requirements, or deployment notes..."
                            />
                        </FormField>

                        {/* Campuses / Branches Repeater */}
                        <div className="space-y-3 border-t border-border pt-5">
                            <div className="flex items-center justify-between">
                                <div>
                                    <h3 className="text-sm font-bold text-foreground">School Campuses / Branches (Optional)</h3>
                                    <p className="text-xs text-muted-foreground">
                                        Add branches now or let the school submit them via their public KYC link.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={addBranchRow}
                                    className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-input bg-card px-3 text-xs font-semibold text-primary hover:bg-secondary"
                                >
                                    <Plus className="size-3.5" /> Add Campus / Branch
                                </button>
                            </div>

                            {form.data.branches.map((branch, idx) => (
                                <div key={idx} className="grid gap-3 rounded-xl border border-border bg-muted/30 p-4 md:grid-cols-6">
                                    <div className="md:col-span-2">
                                        <label className="mb-1 block text-xs font-semibold text-foreground">Branch Name *</label>
                                        <Input
                                            value={branch.name}
                                            onChange={(e) => updateBranchRow(idx, 'name', e.target.value)}
                                            placeholder="e.g. Main Campus / CMC Branch"
                                        />
                                    </div>
                                    <div>
                                        <label className="mb-1 block text-xs font-semibold text-foreground">Student Count</label>
                                        <Input
                                            type="number"
                                            min={0}
                                            value={String(branch.student_count)}
                                            onChange={(e) => updateBranchRow(idx, 'student_count', Number(e.target.value || 0))}
                                        />
                                    </div>
                                    <div>
                                        <label className="mb-1 block text-xs font-semibold text-foreground">Grades From–To</label>
                                        <div className="grid grid-cols-2 gap-1.5">
                                            <Input
                                                value={branch.grade_from}
                                                onChange={(e) => updateBranchRow(idx, 'grade_from', e.target.value)}
                                                placeholder="KG"
                                            />
                                            <Input
                                                value={branch.grade_to}
                                                onChange={(e) => updateBranchRow(idx, 'grade_to', e.target.value)}
                                                placeholder="12"
                                            />
                                        </div>
                                    </div>
                                    <div>
                                        <label className="mb-1 block text-xs font-semibold text-foreground">Contact Phone</label>
                                        <Input
                                            value={branch.contact_phone}
                                            onChange={(e) => updateBranchRow(idx, 'contact_phone', e.target.value)}
                                            placeholder="+251..."
                                        />
                                    </div>
                                    <div className="flex items-end justify-between gap-2">
                                        <div className="flex-1">
                                            <label className="mb-1 block text-xs font-semibold text-foreground">Address</label>
                                            <Input
                                                value={branch.address}
                                                onChange={(e) => updateBranchRow(idx, 'address', e.target.value)}
                                                placeholder="Location"
                                            />
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => removeBranchRow(idx)}
                                            aria-label="Remove branch"
                                            className="inline-grid size-10 shrink-0 place-items-center rounded-lg text-red-600 hover:bg-red-50"
                                        >
                                            <Trash2 className="size-4" />
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </section>

                <div className="flex items-center justify-end gap-3">
                    <ButtonLink href={isEdit && school ? `/crm/schools/${school.id}` : '/crm/schools'} variant="outline">
                        Cancel
                    </ButtonLink>
                    <Button type="submit" loading={form.processing}>
                        {isEdit ? 'Save Changes' : 'Create School & Start Onboarding'}
                    </Button>
                </div>
            </form>
        </>
    );
}

SchoolFormPage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
