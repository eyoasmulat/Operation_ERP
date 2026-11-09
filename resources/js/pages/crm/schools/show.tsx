import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Calendar,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    Download,
    ExternalLink,
    Eye,
    EyeOff,
    FileCheck2,
    FileText,
    Pencil,
    Plus,
    Send,
    Settings2,
    ShieldCheck,
    Ticket as TicketIcon,
    Trash2,
    Upload,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import AuditHistory from '../../../components/audit/audit-history';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav, { type SubnavItem } from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import Textarea from '../../../components/ui/textarea';
import AppLayout from '../../../layouts/app-layout';

type BranchItem = {
    id: number;
    name: string;
    address: string | null;
    contact_name: string | null;
    contact_phone: string | null;
    student_count: number;
    grade_from: string | null;
    grade_to: string | null;
    is_main: boolean;
};

type ChecklistItemRow = {
    id: number;
    stage_key: string;
    group_name: string | null;
    title: string;
    description: string | null;
    status: string;
    is_completed: boolean;
    is_overdue: boolean;
    assigned_to_user_id: number | null;
    assigned_to: { id: number; name: string } | null;
    due_date: string | null;
    due_date_formatted: string | null;
    remind_days_before: number;
    completed_at: string | null;
    completed_by: string | null;
    task_id: number | null;
    task: { id: number; task_number: string; title: string; status: string } | null;
};

type ChecklistStageGroup = {
    key: string;
    label: string;
    order: number;
    total: number;
    completed: number;
    is_current: boolean;
    is_done: boolean;
    has_overdue: boolean;
    items: ChecklistItemRow[];
};

type TicketRow = {
    id: number;
    ticket_number: string;
    title: string;
    status: string;
    priority: string;
    severity: string | null;
    target_resolution_on: string | null;
    owner: string | null;
    type: string | null;
    channel: string | null;
    is_sla_breached: boolean;
    created_at: string | null;
};

type ActivityRow = {
    id: number;
    number: string;
    type: string;
    status: string;
    subject: string;
    body: string | null;
    due_at: string | null;
    starts_at: string | null;
    completed_at: string | null;
    owner: string | null;
    assigned_to: string | null;
    host_meeting: { id: number; meeting_number: string; title: string; status: string } | null;
};

type SchoolDetail = {
    id: number;
    number: string;
    code: string | null;
    name: string;
    status: string;
    onboarding_stage: string;
    stage_label: string;
    overdue_stage_label: string | null;
    progress_percent: number;
    kyc_status: string;
    kyc_sent_at: string | null;
    kyc_received_at: string | null;
    kyc_verified_at: string | null;
    kyc_verifier: string | null;
    kyc_notes: string | null;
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
    notes: string | null;
    school_type: { id: number; name: string } | null;
    lead_source: { id: number; name: string } | null;
    sales_owner: { id: number; name: string } | null;
    implementation_owner: { id: number; name: string } | null;
    organization: { id: number; number: string; name: string } | null;
    primary_contact: { id: number; number: string; name: string } | null;
    customer: { id: number; number: string } | null;
    organizational_unit: { id: number; name: string } | null;
    project: { id: number; project_number: string; name: string } | null;
    branches: BranchItem[];
};

type RequiredDocumentRow = {
    category_id: number;
    code: string;
    name: string;
    position: number;
    is_active: boolean;
    is_received: boolean;
    status_label: string;
    document: {
        id: number;
        original_filename: string;
        mime_type: string | null;
        size_bytes: number;
        uploaded_by: string | null;
        uploaded_at: string | null;
        download_url: string;
    } | null;
};

type Props = {
    school: SchoolDetail;
    section: 'overview' | 'checklist' | 'branches' | 'documents' | 'tickets' | 'activities';
    checklistStages: ChecklistStageGroup[];
    requiredDocuments?: RequiredDocumentRow[];
    tickets: TicketRow[];
    ticketTypes: { id: number; name: string; code: string }[];
    activities: ActivityRow[];
    users: { id: number; name: string }[];
    can: { update: boolean; delete: boolean };
};

function Detail({ label, children }: { label: string; children?: ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-semibold text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-sm font-semibold text-foreground">{children || <span className="font-normal text-muted-foreground">—</span>}</dd>
        </div>
    );
}

export default function SchoolShowPage() {
    const {
        school,
        section = 'overview',
        checklistStages = [],
        requiredDocuments = [],
        tickets = [],
        ticketTypes = [],
        activities = [],
        users = [],
        can,
    } = usePage<Props>().props;

    const [uploadingCategoryId, setUploadingCategoryId] = useState<number | null>(null);
    const [collapsedStages, setCollapsedStages] = useState<Record<string, boolean>>({});
    const [showAddChecklistForm, setShowAddChecklistForm] = useState(false);
    const [showInactiveDocs, setShowInactiveDocs] = useState(false);

    const activeDocuments = requiredDocuments.filter((d) => d.is_active);
    const inactiveDocuments = requiredDocuments.filter((d) => !d.is_active);
    const visibleDocuments = showInactiveDocs ? requiredDocuments : activeDocuments;
    const receivedDocsCount = activeDocuments.filter((d) => d.is_received).length;

    const newChecklistForm = useForm({
        stage_key: school.onboarding_stage,
        group_name: 'General',
        title: '',
        description: '',
        assigned_to_user_id: '',
        due_date: '',
        remind_days_before: '1',
    });

    const newDocForm = useForm({
        name: '',
        code: '',
    });

    function toggleStageCollapse(stageKey: string) {
        setCollapsedStages((prev) => ({ ...prev, [stageKey]: !prev[stageKey] }));
    }

    function submitNewDocumentRequirement(e: FormEvent) {
        e.preventDefault();
        newDocForm.post('/crm/schools/document-requirements', {
            preserveScroll: true,
            onSuccess: () => newDocForm.reset(),
        });
    }

    const branchForm = useForm({
        name: '',
        address: '',
        contact_name: '',
        contact_phone: '',
        student_count: '0',
        grade_from: school.grade_from ?? '',
        grade_to: school.grade_to ?? '',
        is_main: school.branches.length === 0,
    });

    const kycVerifyForm = useForm({
        notes: school.kyc_notes ?? '',
    });

    const ticketForm = useForm({
        customer_id: school.customer?.id ? String(school.customer.id) : '',
        ticket_type_id: ticketTypes[0]?.id ? String(ticketTypes[0].id) : '',
        title: '',
        description: '',
        priority: 'medium',
        severity: 'medium',
        channel: 'phone',
    });

    const activityForm = useForm({
        related_type: 'customer',
        related_id: school.customer?.id ? String(school.customer.id) : '',
        type: 'meeting',
        status: 'planned',
        subject: '',
        body: '',
        due_at: '',
        starts_at: '',
        ends_at: '',
        location: '',
    });

    const subnavItems: SubnavItem[] = [
        { label: 'Overview', href: `/crm/schools/${school.id}`, exact: true },
        { label: `Onboarding Checklist (${school.progress_percent}%)`, href: `/crm/schools/${school.id}/checklist` },
        { label: `Branches & KYC (${school.branches.length})`, href: `/crm/schools/${school.id}/branches` },
        { label: `KYC Documents (${receivedDocsCount}/${activeDocuments.length})`, href: `/crm/schools/${school.id}/documents` },
        { label: `Support Tickets (${tickets.length})`, href: `/crm/schools/${school.id}/tickets` },
        { label: `Activities & Trainings (${activities.length})`, href: `/crm/schools/${school.id}/activities` },
    ];

    function uploadRequiredDocument(categoryId: number, file: File | null) {
        if (!file) {
            return;
        }
        setUploadingCategoryId(categoryId);
        router.post(
            `/crm/schools/${school.id}/documents`,
            {
                document_category_id: categoryId,
                file,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onFinish: () => setUploadingCategoryId(null),
            },
        );
    }

    function deleteRequiredDocument(documentId: number) {
        router.delete(`/crm/schools/${school.id}/documents/${documentId}`, {
            preserveScroll: true,
        });
    }

    function submitChecklistItem(e: FormEvent) {
        e.preventDefault();
        newChecklistForm.post(`/crm/schools/${school.id}/checklist`, {
            preserveScroll: true,
            onSuccess: () => newChecklistForm.reset('title', 'description', 'due_date'),
        });
    }

    function submitBranch(e: FormEvent) {
        e.preventDefault();
        branchForm.post(`/crm/schools/${school.id}/branches`, {
            preserveScroll: true,
            onSuccess: () => branchForm.reset('name', 'address', 'contact_name', 'contact_phone', 'student_count'),
        });
    }

    function submitVerifyKyc(e: FormEvent) {
        e.preventDefault();
        kycVerifyForm.post(`/crm/schools/${school.id}/kyc/verify`, { preserveScroll: true });
    }

    function submitTicket(e: FormEvent) {
        e.preventDefault();
        ticketForm.post('/crm/tickets', {
            preserveScroll: true,
            onSuccess: () => ticketForm.reset('title', 'description'),
        });
    }

    function submitActivity(e: FormEvent) {
        e.preventDefault();
        activityForm.post('/crm/activities', {
            preserveScroll: true,
            onSuccess: () => activityForm.reset('subject', 'body', 'due_at', 'starts_at', 'ends_at', 'location'),
        });
    }

    return (
        <>
            <Head title={`${school.name} · Schools · CRM`} />
            <PageHeader
                variant="hero"
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/leads' },
                    { label: 'Schools', href: '/crm/schools' },
                    { label: school.name },
                ]}
                title={school.name}
                description={`${school.number}${school.code ? ` · Code: ${school.code}` : ''} · Stage: ${school.stage_label} (${school.progress_percent}% complete)`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {can.update && school.kyc_status === 'not_sent' && (
                            <button
                                type="button"
                                onClick={() => router.post(`/crm/schools/${school.id}/kyc/send`, {}, { preserveScroll: true })}
                                className="inline-flex h-10 items-center gap-1.5 rounded-xl border border-input bg-card px-3.5 text-xs font-semibold text-primary shadow-2xs hover:bg-secondary"
                            >
                                <Send className="size-3.5" />
                                Mark KYC Sent
                            </button>
                        )}
                        {school.customer && (
                            <ButtonLink href={`/crm/tickets/create?customer_id=${school.customer.id}`} variant="outline">
                                <TicketIcon className="size-4" />
                                New Ticket
                            </ButtonLink>
                        )}
                        {school.customer && (
                            <ButtonLink
                                href={`/crm/activities/create?type=meeting&related_type=customer&related_id=${school.customer.id}`}
                                variant="outline"
                            >
                                <Calendar className="size-4" />
                                Schedule Training / Meeting
                            </ButtonLink>
                        )}
                        {can.update && (
                            <ButtonLink href={`/crm/schools/${school.id}/edit`}>
                                <Pencil className="size-4" />
                                Edit School
                            </ButtonLink>
                        )}
                    </div>
                }
            />

            {/* Dynamic Multi-Stage Horizontal Stepper Bar */}
            <div className="mb-6 overflow-x-auto rounded-2xl border border-border bg-card p-4 shadow-2xs">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                        <span className="text-xs font-bold tracking-wider text-muted-foreground uppercase">
                            {checklistStages.length}-Stage Implementation Pipeline
                        </span>
                        {school.overdue_stage_label && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700">
                                <AlertTriangle className="size-3.5" />
                                {school.overdue_stage_label}
                            </span>
                        )}
                    </div>
                    <div className="flex items-center gap-3">
                        <span className="font-mono text-xs font-bold text-primary">{school.progress_percent}% Overall Completion</span>
                        {can.update && (
                            <Link
                                href="/crm/schools/stage-tasks"
                                className="inline-flex items-center gap-1 text-xs font-semibold text-muted-foreground hover:text-primary"
                            >
                                <Settings2 className="size-3.5" />
                                Stage Categories & Tasks
                            </Link>
                        )}
                    </div>
                </div>
                <div className="grid min-w-[920px] grid-cols-6 gap-2 xl:grid-cols-12">
                    {checklistStages.map((stage) => {
                        const tone = stage.is_done
                            ? 'border-emerald-300 bg-emerald-50/80 text-emerald-900'
                            : stage.has_overdue
                              ? 'border-red-300 bg-red-50 text-red-900'
                              : stage.is_current
                                ? 'border-[#BED6F7] bg-(--ait-card-header-well) text-primary ring-2 ring-primary/20'
                                : 'border-border bg-muted/40 text-muted-foreground';

                        return (
                            <Link
                                key={stage.key}
                                href={`/crm/schools/${school.id}/checklist`}
                                className={`flex flex-col justify-between rounded-xl border p-2 transition-all hover:shadow-xs ${tone}`}
                            >
                                <div className="flex items-center justify-between text-[10px] font-bold">
                                    <span>#{stage.order}</span>
                                    <span className="font-mono">
                                        {stage.completed}/{stage.total}
                                    </span>
                                </div>
                                <div className="mt-1 truncate text-[11px] font-bold" title={stage.label}>
                                    {stage.label}
                                </div>
                            </Link>
                        );
                    })}
                </div>
            </div>

            <ModuleSubnav items={subnavItems} className="flex lg:flex" />
            <FlashMessage />

            <div className="space-y-6">
                {/* SECTION 1: OVERVIEW */}
                {section === 'overview' && (
                    <>
                        <div className="grid gap-6 lg:grid-cols-3">
                            {/* School Identity & Contact */}
                            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                                <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                    <h2 className="text-sm font-bold text-foreground">School Profile & Contact</h2>
                                </header>
                                <dl className="grid gap-4 p-5 sm:grid-cols-2">
                                    <Detail label="School Number">{school.number}</Detail>
                                    <Detail label="School Code">{school.code}</Detail>
                                    <Detail label="School Type">{school.school_type?.name}</Detail>
                                    <Detail label="Lead Source">{school.lead_source?.name}</Detail>
                                    <Detail label="Total Students">{school.total_student_count.toLocaleString()}</Detail>
                                    <Detail label="Grade Range">
                                        {school.grade_from || school.grade_to
                                            ? `${school.grade_from ?? '?'} – ${school.grade_to ?? '?'}`
                                            : null}
                                    </Detail>
                                    <Detail label="Contact Person">{school.contact_name}</Detail>
                                    <Detail label="Contact Phone">{school.contact_phone}</Detail>
                                    <div className="sm:col-span-2">
                                        <Detail label="Contact Email">{school.contact_email}</Detail>
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Detail label="Address">{school.address}</Detail>
                                    </div>
                                </dl>
                            </section>

                            {/* Bank Branch & District Partner */}
                            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                                <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                    <h2 className="text-sm font-bold text-foreground">Bank Branch & District Partner</h2>
                                </header>
                                <dl className="grid gap-4 p-5 sm:grid-cols-2">
                                    <div className="sm:col-span-2">
                                        <Detail label="Bank Branch Name">{school.bank_manager_branch_name}</Detail>
                                    </div>
                                    <Detail label="Bank Manager Name">{school.bank_manager_name}</Detail>
                                    <Detail label="Bank Manager Phone">{school.bank_manager_phone}</Detail>
                                    <div className="sm:col-span-2 border-t border-border pt-3">
                                        <Detail label="District Name">{school.district_name}</Detail>
                                    </div>
                                    <Detail label="District Manager Name">{school.district_manager_name}</Detail>
                                    <Detail label="District Manager Phone">{school.district_manager_phone}</Detail>
                                </dl>
                            </section>

                            {/* Ownership & Synced CRM/ERP Records */}
                            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                                <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                    <h2 className="text-sm font-bold text-foreground">Ownership & Linked ERP Records</h2>
                                </header>
                                <dl className="grid gap-4 p-5 sm:grid-cols-2">
                                    <Detail label="Sales Owner">{school.sales_owner?.name}</Detail>
                                    <Detail label="Implementation Owner">{school.implementation_owner?.name ?? 'Unassigned'}</Detail>
                                    <Detail label="KYC Status">
                                        <StatusBadge status={school.kyc_status} label={school.kyc_status.replace('_', ' ')} />
                                    </Detail>
                                    <Detail label="Lifecycle Status">
                                        <StatusBadge status={school.status} label={school.status} />
                                    </Detail>
                                    <Detail label="CRM Customer">
                                        {school.customer ? (
                                            <Link href={`/crm/customers/${school.customer.id}`} className="text-primary hover:underline">
                                                {school.customer.number}
                                            </Link>
                                        ) : null}
                                    </Detail>
                                    <Detail label="CRM Organization">
                                        {school.organization ? (
                                            <Link href={`/crm/organizations/${school.organization.id}`} className="text-primary hover:underline">
                                                {school.organization.number}
                                            </Link>
                                        ) : null}
                                    </Detail>
                                    <Detail label="Organizational Unit">{school.organizational_unit?.name}</Detail>
                                    <Detail label="Linked Project">
                                        {school.project ? (
                                            <Link href={`/projects/${school.project.id}`} className="text-primary hover:underline">
                                                {school.project.project_number}
                                            </Link>
                                        ) : null}
                                    </Detail>
                                </dl>
                            </section>
                        </div>

                        {school.notes && (
                            <section className="rounded-2xl border border-border bg-card p-5 shadow-2xs">
                                <h3 className="text-xs font-bold tracking-wider text-muted-foreground uppercase">Onboarding Notes</h3>
                                <p className="mt-2 whitespace-pre-line text-sm text-foreground">{school.notes}</p>
                            </section>
                        )}

                        {school.customer && <AuditHistory type="customer" id={school.customer.id} />}
                    </>
                )}

                {/* SECTION 2: DYNAMIC MULTI-STAGE ONBOARDING CHECKLIST */}
                {section === 'checklist' && (
                    <div className="space-y-5">
                        {can.update && (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-card px-5 py-3.5 shadow-2xs">
                                <div>
                                    <h2 className="text-sm font-bold text-foreground">School Onboarding & Implementation Checklist</h2>
                                    <p className="text-xs text-muted-foreground">
                                        Assigning a checklist item automatically creates and syncs a real ERP Task so the employee sees it in Tasks & Weekly Plans.
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <ButtonLink href="/crm/schools/stage-categories" variant="outline">
                                        <Settings2 className="size-4" /> Stage Categories
                                    </ButtonLink>
                                    <ButtonLink href="/crm/schools/stage-tasks" variant="outline">
                                        <Settings2 className="size-4" /> Stage Tasks
                                    </ButtonLink>
                                    <Button
                                        type="button"
                                        variant={showAddChecklistForm ? 'secondary' : 'primary'}
                                        onClick={() => setShowAddChecklistForm((v) => !v)}
                                    >
                                        <Plus className="size-4" /> {showAddChecklistForm ? 'Hide Custom Task Form' : 'Add Custom Task to School'}
                                    </Button>
                                </div>
                            </div>
                        )}

                        {can.update && showAddChecklistForm && (
                            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                                <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                                    <h3 className="text-xs font-bold tracking-wider text-foreground uppercase">
                                        Add Custom Checklist Item for {school.name}
                                    </h3>
                                </header>
                                <form onSubmit={submitChecklistItem} className="grid gap-4 p-5 md:grid-cols-7">
                                    <div>
                                        <FormField label="Stage" htmlFor="chk_stage" required>
                                            <Select
                                                id="chk_stage"
                                                value={newChecklistForm.data.stage_key}
                                                onChange={(e) => newChecklistForm.setData('stage_key', e.target.value)}
                                            >
                                                {checklistStages.map((s) => (
                                                    <option key={s.key} value={s.key}>
                                                        {s.order}. {s.label}
                                                    </option>
                                                ))}
                                            </Select>
                                        </FormField>
                                    </div>
                                    <div>
                                        <FormField label="Sub-Group" htmlFor="chk_group">
                                            <Input
                                                id="chk_group"
                                                value={newChecklistForm.data.group_name}
                                                onChange={(e) => newChecklistForm.setData('group_name', e.target.value)}
                                                placeholder="General"
                                            />
                                        </FormField>
                                    </div>
                                    <div className="md:col-span-2">
                                        <FormField label="Task Title" htmlFor="chk_title" error={newChecklistForm.errors.title} required>
                                            <Input
                                                id="chk_title"
                                                value={newChecklistForm.data.title}
                                                onChange={(e) => newChecklistForm.setData('title', e.target.value)}
                                                placeholder="e.g. Configure grade 9-12 tuition fee schedule"
                                            />
                                        </FormField>
                                    </div>
                                    <div>
                                        <FormField label="Assign To" htmlFor="chk_assignee">
                                            <Select
                                                id="chk_assignee"
                                                value={newChecklistForm.data.assigned_to_user_id}
                                                onChange={(e) => newChecklistForm.setData('assigned_to_user_id', e.target.value)}
                                            >
                                                <option value="">Unassigned</option>
                                                {users.map((u) => (
                                                    <option key={u.id} value={u.id}>
                                                        {u.name}
                                                    </option>
                                                ))}
                                            </Select>
                                        </FormField>
                                    </div>
                                    <div>
                                        <FormField label="Due Date" htmlFor="chk_due">
                                            <Input
                                                id="chk_due"
                                                type="date"
                                                value={newChecklistForm.data.due_date}
                                                onChange={(e) => newChecklistForm.setData('due_date', e.target.value)}
                                            />
                                        </FormField>
                                    </div>
                                    <div className="flex items-end">
                                        <Button type="submit" loading={newChecklistForm.processing} className="w-full">
                                            <Plus className="size-4" /> Add Task
                                        </Button>
                                    </div>
                                </form>
                            </section>
                        )}

                        {checklistStages.map((stage) => {
                            const isCollapsed = Boolean(collapsedStages[stage.key]);
                            const headerClass = stage.is_done
                                ? 'bg-emerald-600 text-white'
                                : stage.has_overdue
                                  ? 'bg-red-500 text-white'
                                  : 'border-b border-border bg-(--ait-card-header-well) text-foreground';

                            let lastGroupName: string | null = null;

                            return (
                                <section key={stage.key} className="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                    <button
                                        type="button"
                                        onClick={() => toggleStageCollapse(stage.key)}
                                        className={`flex w-full items-center justify-between gap-3 px-5 py-3 text-left transition-colors ${headerClass}`}
                                    >
                                        <div className="flex flex-wrap items-center gap-2.5">
                                            <h3 className="text-sm font-bold">{stage.label}</h3>
                                            {stage.is_done && (
                                                <span className="rounded bg-white/20 px-2 py-0.5 text-[11px] font-bold text-white">
                                                    Completed
                                                </span>
                                            )}
                                            {!stage.is_done && stage.has_overdue && (
                                                <span className="rounded bg-white/25 px-2 py-0.5 text-[11px] font-bold text-white">
                                                    Overdue
                                                </span>
                                            )}
                                            {!stage.is_done && !stage.has_overdue && stage.is_current && (
                                                <span className="rounded bg-primary/15 px-2 py-0.5 text-[11px] font-bold text-primary">
                                                    Current Stage
                                                </span>
                                            )}
                                        </div>
                                        <div className="flex items-center gap-3">
                                            <span
                                                className={`font-mono text-xs font-bold ${
                                                    stage.is_done || stage.has_overdue ? 'text-white/90' : 'text-muted-foreground'
                                                }`}
                                            >
                                                {stage.completed}/{stage.total}
                                            </span>
                                            {isCollapsed ? <ChevronRight className="size-4" /> : <ChevronDown className="size-4" />}
                                        </div>
                                    </button>

                                    {!isCollapsed && (
                                        <div className="divide-y divide-border">
                                            {stage.items.map((item) => {
                                                const showGroupHeader = Boolean(item.group_name && item.group_name !== lastGroupName);
                                                if (item.group_name) {
                                                    lastGroupName = item.group_name;
                                                }

                                                return (
                                                    <div key={item.id}>
                                                        {showGroupHeader && (
                                                            <div className="border-b border-border bg-slate-50/70 px-5 py-2 text-[11px] font-bold tracking-wider text-primary uppercase">
                                                                {item.group_name}
                                                            </div>
                                                        )}
                                                        <div
                                                            className={`flex flex-wrap items-center justify-between gap-4 px-5 py-3.5 ${
                                                                item.is_overdue ? 'bg-red-50/35' : ''
                                                            }`}
                                                        >
                                                            <div className="min-w-56 flex-1 space-y-1">
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <span
                                                                        className={`text-sm font-semibold ${
                                                                            item.is_completed
                                                                                ? 'text-muted-foreground line-through'
                                                                                : 'text-foreground'
                                                                        }`}
                                                                    >
                                                                        {item.title}
                                                                    </span>
                                                                    {item.is_overdue && (
                                                                        <span className="rounded bg-red-500 px-2 py-0.5 text-[11px] font-bold text-white">
                                                                            Overdue
                                                                        </span>
                                                                    )}
                                                                    {item.task && (
                                                                        <Link
                                                                            href={`/tasks/${item.task.id}`}
                                                                            className="inline-flex items-center gap-1 rounded bg-secondary px-2 py-0.5 font-mono text-[11px] font-semibold text-primary hover:underline"
                                                                        >
                                                                            {item.task.task_number}
                                                                            <ExternalLink className="size-3" />
                                                                        </Link>
                                                                    )}
                                                                </div>
                                                                <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                                                                    {item.due_date_formatted && <span>Due {item.due_date_formatted}</span>}
                                                                    {item.completed_at && (
                                                                        <span>
                                                                            Completed {item.completed_at.slice(0, 10)}
                                                                            {item.completed_by ? ` by ${item.completed_by}` : ''}
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            </div>

                                                            {can.update && (
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <select
                                                                        aria-label={`Status for ${item.title}`}
                                                                        value={item.status}
                                                                        onChange={(e) =>
                                                                            router.patch(
                                                                                `/crm/schools/${school.id}/checklist/${item.id}`,
                                                                                { status: e.target.value },
                                                                                { preserveScroll: true },
                                                                            )
                                                                        }
                                                                        className="h-9 min-w-32 rounded-lg border border-input bg-card px-2.5 text-xs font-medium text-foreground"
                                                                    >
                                                                        <option value="pending">Pending</option>
                                                                        <option value="in_progress">In Progress</option>
                                                                        <option value="completed">Completed</option>
                                                                        <option value="skipped">Skipped</option>
                                                                    </select>

                                                                    <select
                                                                        aria-label={`Assign ${item.title}`}
                                                                        value={item.assigned_to_user_id ? String(item.assigned_to_user_id) : ''}
                                                                        onChange={(e) =>
                                                                            router.patch(
                                                                                `/crm/schools/${school.id}/checklist/${item.id}`,
                                                                                {
                                                                                    assigned_to_user_id: e.target.value
                                                                                        ? Number(e.target.value)
                                                                                        : null,
                                                                                },
                                                                                { preserveScroll: true },
                                                                            )
                                                                        }
                                                                        className="h-9 min-w-36 rounded-lg border border-input bg-card px-2.5 text-xs font-medium text-foreground"
                                                                    >
                                                                        <option value="">Unassigned</option>
                                                                        {users.map((u) => (
                                                                            <option key={u.id} value={u.id}>
                                                                                {u.name}
                                                                            </option>
                                                                        ))}
                                                                    </select>

                                                                    <input
                                                                        type="date"
                                                                        aria-label={`Due date for ${item.title}`}
                                                                        value={item.due_date ?? ''}
                                                                        onChange={(e) =>
                                                                            router.patch(
                                                                                `/crm/schools/${school.id}/checklist/${item.id}`,
                                                                                { due_date: e.target.value || null },
                                                                                { preserveScroll: true },
                                                                            )
                                                                        }
                                                                        className="h-9 rounded-lg border border-input bg-card px-2.5 text-xs text-foreground"
                                                                    />

                                                                    <div className="flex items-center gap-1 rounded-lg border border-input bg-card px-2">
                                                                        <span className="text-[11px] text-muted-foreground">Remind</span>
                                                                        <input
                                                                            type="number"
                                                                            min={0}
                                                                            max={60}
                                                                            aria-label={`Remind days before for ${item.title}`}
                                                                            defaultValue={item.remind_days_before}
                                                                            onBlur={(e) => {
                                                                                const nextVal = Number(e.target.value || 0);
                                                                                if (nextVal !== item.remind_days_before) {
                                                                                    router.patch(
                                                                                        `/crm/schools/${school.id}/checklist/${item.id}`,
                                                                                        { remind_days_before: nextVal },
                                                                                        { preserveScroll: true },
                                                                                    );
                                                                                }
                                                                            }}
                                                                            className="h-8 w-12 bg-transparent text-center text-xs font-medium text-foreground focus:outline-none"
                                                                        />
                                                                    </div>
                                                                </div>
                                                            )}
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </section>
                            );
                        })}
                    </div>
                )}

                {/* SECTION 3: BRANCHES & KYC */}
                {section === 'branches' && (
                    <div className="space-y-6">
                        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                            <header className="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                <div>
                                    <h2 className="text-sm font-bold text-foreground">KYC & Verification Status</h2>
                                    <p className="text-xs text-muted-foreground">
                                        Internal employee workflow for tracking school KYC request, received branches/documents, and verification.
                                    </p>
                                </div>
                                <StatusBadge status={school.kyc_status} label={`KYC: ${school.kyc_status.replace('_', ' ')}`} />
                            </header>
                            <div className="space-y-4 p-5">
                                {can.update && (
                                    <div className="flex flex-wrap items-center gap-2">
                                        {school.kyc_status === 'not_sent' && (
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/crm/schools/${school.id}/kyc/send`, {}, { preserveScroll: true })}
                                                className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-input bg-card px-3.5 text-xs font-semibold text-primary hover:bg-secondary"
                                            >
                                                <Send className="size-3.5" />
                                                Mark KYC Requested / Sent
                                            </button>
                                        )}
                                        {(school.kyc_status === 'not_sent' || school.kyc_status === 'sent') && (
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/crm/schools/${school.id}/kyc/submit`, {}, { preserveScroll: true })}
                                                className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-input bg-card px-3.5 text-xs font-semibold text-foreground hover:bg-secondary"
                                            >
                                                <CheckCircle2 className="size-3.5 text-primary" />
                                                Mark KYC Received
                                            </button>
                                        )}
                                    </div>
                                )}

                                {can.update && school.kyc_status !== 'verified' && (
                                    <form onSubmit={submitVerifyKyc} className="flex flex-wrap items-end gap-3 border-t border-border pt-4">
                                        <div className="min-w-64 flex-1">
                                            <FormField label="Verification Notes (Optional)" htmlFor="kyc_verify_notes">
                                                <Input
                                                    id="kyc_verify_notes"
                                                    value={kycVerifyForm.data.notes}
                                                    onChange={(e) => kycVerifyForm.setData('notes', e.target.value)}
                                                    placeholder="Confirmed bank branch, merchant account, and student counts..."
                                                />
                                            </FormField>
                                        </div>
                                        <Button type="submit" loading={kycVerifyForm.processing}>
                                            <ShieldCheck className="size-4" /> Verify KYC & Advance Stage
                                        </Button>
                                    </form>
                                )}
                            </div>
                        </section>

                        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                            <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                <div>
                                    <h2 className="text-sm font-bold text-foreground">
                                        School Campuses / Branches ({school.branches.length})
                                    </h2>
                                    <p className="text-xs text-muted-foreground">
                                        Total Student Rollup: <span className="font-mono font-bold text-foreground">{school.total_student_count.toLocaleString()}</span> students
                                    </p>
                                </div>
                            </header>
                            <div className="p-5">
                                {school.branches.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">No branches recorded yet.</p>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-sm">
                                            <thead>
                                                <tr className="border-b border-border text-xs font-bold text-muted-foreground uppercase">
                                                    <th className="pb-2.5">Branch Name</th>
                                                    <th className="pb-2.5">Address</th>
                                                    <th className="pb-2.5">Contact</th>
                                                    <th className="pb-2.5">Grades</th>
                                                    <th className="pb-2.5 text-right">Students</th>
                                                    {can.update && <th className="pb-2.5 text-right">Actions</th>}
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-border">
                                                {school.branches.map((b) => (
                                                    <tr key={b.id}>
                                                        <td className="py-3 font-semibold text-foreground">
                                                            {b.name}
                                                            {b.is_main && (
                                                                <span className="ml-2 rounded bg-secondary px-1.5 py-0.5 text-[10px] font-bold text-primary">
                                                                    Main
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="py-3 text-muted-foreground">{b.address || '—'}</td>
                                                        <td className="py-3 text-muted-foreground">
                                                            {[b.contact_name, b.contact_phone].filter(Boolean).join(' · ') || '—'}
                                                        </td>
                                                        <td className="py-3 text-muted-foreground">
                                                            {b.grade_from || b.grade_to ? `${b.grade_from ?? '?'} – ${b.grade_to ?? '?'}` : '—'}
                                                        </td>
                                                        <td className="py-3 text-right font-mono font-bold text-foreground">
                                                            {b.student_count.toLocaleString()}
                                                        </td>
                                                        {can.update && (
                                                            <td className="py-3 text-right">
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        router.delete(`/crm/schools/${school.id}/branches/${b.id}`, {
                                                                            preserveScroll: true,
                                                                        })
                                                                    }
                                                                    className="inline-flex items-center gap-1 text-xs font-semibold text-red-600 hover:underline"
                                                                >
                                                                    <Trash2 className="size-3.5" /> Remove
                                                                </button>
                                                            </td>
                                                        )}
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}

                                {can.update && (
                                    <form onSubmit={submitBranch} className="mt-5 grid gap-3 border-t border-border pt-4 md:grid-cols-6">
                                        <div className="md:col-span-2">
                                            <FormField label="Branch Name" htmlFor="br_name" error={branchForm.errors.name} required>
                                                <Input
                                                    id="br_name"
                                                    value={branchForm.data.name}
                                                    onChange={(e) => branchForm.setData('name', e.target.value)}
                                                    placeholder="e.g. Bole Campus"
                                                />
                                            </FormField>
                                        </div>
                                        <div>
                                            <FormField label="Students" htmlFor="br_students">
                                                <Input
                                                    id="br_students"
                                                    type="number"
                                                    min={0}
                                                    value={branchForm.data.student_count}
                                                    onChange={(e) => branchForm.setData('student_count', e.target.value)}
                                                />
                                            </FormField>
                                        </div>
                                        <div>
                                            <FormField label="Contact Phone" htmlFor="br_phone">
                                                <Input
                                                    id="br_phone"
                                                    value={branchForm.data.contact_phone}
                                                    onChange={(e) => branchForm.setData('contact_phone', e.target.value)}
                                                />
                                            </FormField>
                                        </div>
                                        <div>
                                            <FormField label="Address" htmlFor="br_addr">
                                                <Input
                                                    id="br_addr"
                                                    value={branchForm.data.address}
                                                    onChange={(e) => branchForm.setData('address', e.target.value)}
                                                />
                                            </FormField>
                                        </div>
                                        <div className="flex items-end">
                                            <Button type="submit" loading={branchForm.processing} className="w-full">
                                                <Plus className="size-4" /> Add Branch
                                            </Button>
                                        </div>
                                    </form>
                                )}
                            </div>
                        </section>
                    </div>
                )}

                {/* SECTION 3B: REQUIRED SCHOOL KYC & MERCHANT ONBOARDING DOCUMENTS (SHOWN IN BOTH 'branches' AND 'documents' TABS) */}
                {(section === 'branches' || section === 'documents') && (
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-bold text-foreground">
                                    Required School KYC & Merchant Onboarding Documents ({receivedDocsCount} / {activeDocuments.length} Active Received)
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    Statutory, legal, and bank/fintech onboarding documents stored in the shared CRM Customer Document Vault. You can add new document requirements or mark unneeded documents inactive.
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2.5">
                                {inactiveDocuments.length > 0 && (
                                    <button
                                        type="button"
                                        onClick={() => setShowInactiveDocs((v) => !v)}
                                        className="inline-flex items-center gap-1 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-semibold text-muted-foreground hover:text-foreground"
                                    >
                                        {showInactiveDocs ? <EyeOff className="size-3.5" /> : <Eye className="size-3.5" />}
                                        {showInactiveDocs
                                            ? `Hide Inactive (${inactiveDocuments.length})`
                                            : `Show Inactive (${inactiveDocuments.length})`}
                                    </button>
                                )}
                                <span
                                    className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ${
                                        receivedDocsCount === activeDocuments.length && activeDocuments.length > 0
                                            ? 'bg-emerald-50 text-emerald-700'
                                            : 'bg-amber-50 text-amber-800'
                                    }`}
                                >
                                    <FileCheck2 className="size-3.5" />
                                    {receivedDocsCount} of {activeDocuments.length} received
                                </span>
                                {school.customer && (
                                    <Link
                                        href={`/crm/customers/${school.customer.id}/documents`}
                                        className="text-xs font-semibold text-primary hover:underline"
                                    >
                                        Open Customer Vault →
                                    </Link>
                                )}
                            </div>
                        </header>

                        {can.update && (
                            <form
                                onSubmit={submitNewDocumentRequirement}
                                className="flex flex-wrap items-end gap-3 border-b border-border bg-muted/20 px-5 py-3"
                            >
                                <div className="min-w-64 flex-1">
                                    <FormField label="Add New Required Document Type" htmlFor="new_doc_req_name" error={newDocForm.errors.name} required>
                                        <Input
                                            id="new_doc_req_name"
                                            value={newDocForm.data.name}
                                            onChange={(e) => newDocForm.setData('name', e.target.value)}
                                            placeholder="e.g. Board resolution for fee collection account"
                                        />
                                    </FormField>
                                </div>
                                <Button type="submit" loading={newDocForm.processing}>
                                    <Plus className="size-4" /> Add Document Requirement
                                </Button>
                            </form>
                        )}

                        <div className="divide-y divide-border">
                            {visibleDocuments.map((docRow, idx) => (
                                <div
                                    key={docRow.category_id}
                                    className={`flex flex-wrap items-center justify-between gap-4 px-5 py-3.5 ${
                                        !docRow.is_active ? 'bg-muted/30 opacity-65' : ''
                                    }`}
                                >
                                    <div className="flex min-w-64 flex-1 items-start gap-3">
                                        <span className="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-bold text-muted-foreground">
                                            {idx + 1}
                                        </span>
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span
                                                    className={`text-sm font-semibold ${
                                                        docRow.is_active ? 'text-foreground' : 'text-muted-foreground line-through'
                                                    }`}
                                                >
                                                    {docRow.name}
                                                </span>
                                                {!docRow.is_active && (
                                                    <span className="rounded bg-muted px-2 py-0.5 text-[10px] font-bold uppercase text-muted-foreground">
                                                        Inactive
                                                    </span>
                                                )}
                                            </div>
                                            {docRow.is_received && docRow.document ? (
                                                <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-emerald-700">
                                                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-700">
                                                        <CheckCircle2 className="size-3.5" /> Received
                                                    </span>
                                                    <span className="font-medium text-foreground">{docRow.document.original_filename}</span>
                                                    <span className="text-muted-foreground">
                                                        ({Math.max(1, Math.round(docRow.document.size_bytes / 1024))} KB
                                                        {docRow.document.uploaded_by ? ` · Uploaded by ${docRow.document.uploaded_by}` : ''})
                                                    </span>
                                                </div>
                                            ) : (
                                                <div className="mt-1 flex items-center gap-1.5 text-xs font-medium text-amber-700">
                                                    <FileText className="size-3.5 text-muted-foreground" />
                                                    <span>Not yet received.</span>
                                                </div>
                                            )}
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {docRow.is_received && docRow.document && (
                                            <a
                                                href={docRow.document.download_url}
                                                className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-muted"
                                            >
                                                <Download className="size-3.5" /> Download
                                            </a>
                                        )}

                                        {can.update && docRow.is_active && (
                                            <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-primary/30 bg-secondary px-3 py-1.5 text-xs font-semibold text-primary hover:bg-secondary/80">
                                                <Upload className="size-3.5" />
                                                <span>
                                                    {uploadingCategoryId === docRow.category_id
                                                        ? 'Uploading...'
                                                        : docRow.is_received
                                                          ? 'Replace File'
                                                          : 'Upload Document'}
                                                </span>
                                                <input
                                                    type="file"
                                                    accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx"
                                                    className="hidden"
                                                    disabled={uploadingCategoryId === docRow.category_id}
                                                    onChange={(e) => {
                                                        const file = e.target.files?.[0] ?? null;
                                                        uploadRequiredDocument(docRow.category_id, file);
                                                        e.target.value = '';
                                                    }}
                                                />
                                            </label>
                                        )}

                                        {can.update && docRow.is_received && docRow.document && (
                                            <button
                                                type="button"
                                                onClick={() => deleteRequiredDocument(docRow.document!.id)}
                                                className="inline-flex items-center gap-1 rounded-lg border border-border px-2.5 py-1.5 text-xs text-destructive hover:bg-red-50"
                                                title="Remove uploaded document"
                                            >
                                                <Trash2 className="size-3.5" />
                                            </button>
                                        )}

                                        {can.update && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.post(
                                                        `/crm/schools/document-requirements/${docRow.category_id}/toggle`,
                                                        {},
                                                        { preserveScroll: true },
                                                    )
                                                }
                                                className={`inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-semibold ${
                                                    docRow.is_active
                                                        ? 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground'
                                                        : 'border-emerald-300 bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                                }`}
                                                title={docRow.is_active ? 'Mark document requirement inactive' : 'Activate document requirement'}
                                            >
                                                {docRow.is_active ? 'Make Inactive' : 'Make Active'}
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                {/* SECTION 4: SUPPORT TICKETS (BRIDGED TO EXISTING CRM TICKETS) */}
                {section === 'tickets' && (
                    <div className="space-y-6">
                        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                            <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                <div>
                                    <h2 className="text-sm font-bold text-foreground">School Support & Operational Tickets</h2>
                                    <p className="text-xs text-muted-foreground">
                                        Powered by the shared ERP/CRM Ticket & SLA engine (linked to Customer {school.customer?.number}).
                                    </p>
                                </div>
                                {school.customer && (
                                    <ButtonLink href={`/crm/tickets/create?customer_id=${school.customer.id}`}>
                                        <Plus className="size-4" /> Full Ticket Form
                                    </ButtonLink>
                                )}
                            </header>
                            <div className="p-5">
                                {tickets.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">No support tickets logged for this school yet.</p>
                                ) : (
                                    <ul className="divide-y divide-border text-sm">
                                        {tickets.map((t) => (
                                            <li key={t.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                                <div>
                                                    <Link href={`/crm/tickets/${t.id}`} className="font-semibold text-primary hover:underline">
                                                        {t.ticket_number} — {t.title}
                                                    </Link>
                                                    <div className="mt-0.5 text-xs text-muted-foreground">
                                                        {t.type ?? 'Ticket'} · Owner: {t.owner ?? '—'} · Created {t.created_at ?? '—'}
                                                    </div>
                                                </div>
                                                <div className="flex items-center gap-2.5">
                                                    {t.is_sla_breached && (
                                                        <span className="rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700">
                                                            SLA Breached
                                                        </span>
                                                    )}
                                                    <StatusBadge status={t.priority} label={t.priority} />
                                                    <StatusBadge status={t.status} label={t.status} />
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}

                                {school.customer && ticketTypes.length > 0 && (
                                    <form onSubmit={submitTicket} className="mt-5 grid gap-4 border-t border-border pt-4 md:grid-cols-4">
                                        <div className="md:col-span-2">
                                            <FormField label="Quick Support Ticket Subject" htmlFor="tkt_title" error={ticketForm.errors.title} required>
                                                <Input
                                                    id="tkt_title"
                                                    value={ticketForm.data.title}
                                                    onChange={(e) => ticketForm.setData('title', e.target.value)}
                                                    placeholder="e.g. Student fee import validation error"
                                                />
                                            </FormField>
                                        </div>
                                        <div>
                                            <FormField label="Ticket Type" htmlFor="tkt_type">
                                                <Select
                                                    id="tkt_type"
                                                    value={ticketForm.data.ticket_type_id}
                                                    onChange={(e) => ticketForm.setData('ticket_type_id', e.target.value)}
                                                >
                                                    {ticketTypes.map((tt) => (
                                                        <option key={tt.id} value={tt.id}>
                                                            {tt.name}
                                                        </option>
                                                    ))}
                                                </Select>
                                            </FormField>
                                        </div>
                                        <div>
                                            <FormField label="Priority" htmlFor="tkt_priority">
                                                <Select
                                                    id="tkt_priority"
                                                    value={ticketForm.data.priority}
                                                    onChange={(e) => ticketForm.setData('priority', e.target.value)}
                                                >
                                                    <option value="low">Low</option>
                                                    <option value="medium">Medium</option>
                                                    <option value="high">High</option>
                                                    <option value="critical">Critical</option>
                                                </Select>
                                            </FormField>
                                        </div>
                                        <div className="md:col-span-3">
                                            <FormField label="Description" htmlFor="tkt_desc" error={ticketForm.errors.description} required>
                                                <Input
                                                    id="tkt_desc"
                                                    value={ticketForm.data.description}
                                                    onChange={(e) => ticketForm.setData('description', e.target.value)}
                                                    placeholder="Describe the school's issue or request..."
                                                />
                                            </FormField>
                                        </div>
                                        <div className="flex items-end">
                                            <Button type="submit" loading={ticketForm.processing} className="w-full">
                                                Create Ticket
                                            </Button>
                                        </div>
                                    </form>
                                )}
                            </div>
                        </section>
                    </div>
                )}

                {/* SECTION 5: ACTIVITIES, KICKOFF MEETINGS & DISTRICT TRAININGS */}
                {section === 'activities' && (
                    <div className="space-y-6">
                        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                            <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                <div>
                                    <h2 className="text-sm font-bold text-foreground">Activities, Kickoff Meetings & District Trainings</h2>
                                    <p className="text-xs text-muted-foreground">
                                        Logged calls, school kickoff meetings, and bank branch / district training sessions.
                                    </p>
                                </div>
                                {school.customer && (
                                    <ButtonLink
                                        href={`/crm/activities/create?type=meeting&related_type=customer&related_id=${school.customer.id}`}
                                    >
                                        <Plus className="size-4" /> Schedule Activity / Meeting
                                    </ButtonLink>
                                )}
                            </header>
                            <div className="p-5">
                                {activities.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">No activities or training events recorded yet.</p>
                                ) : (
                                    <ul className="divide-y divide-border text-sm">
                                        {activities.map((a) => (
                                            <li key={a.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                                <div>
                                                    <div className="flex items-center gap-2">
                                                        <Link href={`/crm/activities/${a.id}`} className="font-semibold text-primary hover:underline">
                                                            {a.subject}
                                                        </Link>
                                                        <span className="rounded bg-muted px-2 py-0.5 text-[11px] font-semibold uppercase text-muted-foreground">
                                                            {a.type}
                                                        </span>
                                                        {a.host_meeting && (
                                                            <Link
                                                                href={`/meetings/${a.host_meeting.id}`}
                                                                className="rounded bg-secondary px-2 py-0.5 font-mono text-[11px] font-semibold text-primary hover:underline"
                                                            >
                                                                Meeting {a.host_meeting.meeting_number}
                                                            </Link>
                                                        )}
                                                    </div>
                                                    {a.body && <p className="mt-1 text-xs text-muted-foreground">{a.body}</p>}
                                                </div>
                                                <div className="flex items-center gap-3 text-xs text-muted-foreground">
                                                    <span>{a.owner ?? '—'}</span>
                                                    <StatusBadge status={a.status} label={a.status} />
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </section>
                    </div>
                )}
            </div>
        </>
    );
}

SchoolShowPage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
