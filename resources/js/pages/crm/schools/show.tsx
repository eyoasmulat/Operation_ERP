import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    Calendar,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    Circle,
    Download,
    ExternalLink,
    FileCheck2,
    FileText,
    MapPin,
    Pencil,
    Plus,
    Send,
    ShieldCheck,
    Ticket as TicketIcon,
    Trash2,
    Upload,
    User as UserIcon,
    X,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav, { type SubnavItem } from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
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
    const [showRoadmap, setShowRoadmap] = useState(false);
    const [selectedStageKey, setSelectedStageKey] = useState<string>('all');
    const [hideCompleted, setHideCompleted] = useState(false);
    const [editingItem, setEditingItem] = useState<ChecklistItemRow | null>(null);
    const [showAddChecklistModal, setShowAddChecklistModal] = useState(false);
    const [showAddBranchModal, setShowAddBranchModal] = useState(false);

    const activeDocuments = requiredDocuments.filter((d) => d.is_active);
    const visibleDocuments = activeDocuments.length > 0 ? activeDocuments : requiredDocuments;
    const receivedDocsCount = activeDocuments.filter((d) => d.is_received).length;

    // Current stage determination
    const currentStage = checklistStages.find((s) => s.is_current) || checklistStages.find((s) => !s.is_done) || checklistStages[0];

    // Filtered checklist stages for checklist tab
    const filteredStages = checklistStages.filter((s) => {
        if (selectedStageKey === 'all') return true;
        return s.key === selectedStageKey;
    });

    // Form for quick task editing modal
    const editItemForm = useForm({
        assigned_to_user_id: '',
        due_date: '',
        remind_days_before: 1,
    });

    const newChecklistForm = useForm({
        stage_key: currentStage?.key ?? school.onboarding_stage,
        group_name: 'General',
        title: '',
        description: '',
        assigned_to_user_id: '',
        due_date: '',
        remind_days_before: '1',
    });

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
        { label: `Campuses & KYC (${school.branches.length})`, href: `/crm/schools/${school.id}/branches` },
        { label: `KYC Documents (${receivedDocsCount}/${activeDocuments.length})`, href: `/crm/schools/${school.id}/documents` },
        { label: `Support Tickets (${tickets.length})`, href: `/crm/schools/${school.id}/tickets` },
        { label: `Activities & Meetings (${activities.length})`, href: `/crm/schools/${school.id}/activities` },
    ];

    function toggleTaskComplete(itemId: number) {
        if (!can.update) return;
        router.post(`/crm/schools/${school.id}/checklist/${itemId}/toggle`, {}, { preserveScroll: true });
    }

    function openEditItem(item: ChecklistItemRow) {
        setEditingItem(item);
        editItemForm.setData({
            assigned_to_user_id: item.assigned_to_user_id ? String(item.assigned_to_user_id) : '',
            due_date: item.due_date ?? '',
            remind_days_before: item.remind_days_before,
        });
    }

    function submitEditItem(e: FormEvent) {
        e.preventDefault();
        if (!editingItem) return;
        editItemForm.patch(`/crm/schools/${school.id}/checklist/${editingItem.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingItem(null),
        });
    }

    function submitChecklistItem(e: FormEvent) {
        e.preventDefault();
        newChecklistForm.post(`/crm/schools/${school.id}/checklist`, {
            preserveScroll: true,
            onSuccess: () => {
                newChecklistForm.reset('title', 'description', 'due_date');
                setShowAddChecklistModal(false);
            },
        });
    }

    function submitBranch(e: FormEvent) {
        e.preventDefault();
        branchForm.post(`/crm/schools/${school.id}/branches`, {
            preserveScroll: true,
            onSuccess: () => {
                branchForm.reset('name', 'address', 'contact_name', 'contact_phone', 'student_count');
                setShowAddBranchModal(false);
            },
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

    function uploadRequiredDocument(categoryId: number, file: File | null) {
        if (!file) return;
        setUploadingCategoryId(categoryId);
        router.post(
            `/crm/schools/${school.id}/documents`,
            { document_category_id: categoryId, file },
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

    // Top 3 pending tasks from the current stage (for the quick-action overview widget)
    const nextPendingTasks = currentStage?.items.filter((i) => !i.is_completed).slice(0, 3) ?? [];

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
                description={`${school.number}${school.code ? ` · Code: ${school.code}` : ''} · Stage: ${school.stage_label}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {can.update && (
                            <ButtonLink href={`/crm/schools/${school.id}/edit`} variant="outline">
                                <Pencil className="size-3.5" />
                                Edit School
                            </ButtonLink>
                        )}
                        {school.customer && (
                            <ButtonLink
                                href={`/crm/tickets/create?customer_id=${school.customer.id}`}
                                variant="outline"
                            >
                                <TicketIcon className="size-3.5" />
                                New Ticket
                            </ButtonLink>
                        )}
                        {can.update && school.kyc_status === 'not_sent' && (
                            <button
                                type="button"
                                onClick={() => router.post(`/crm/schools/${school.id}/kyc/send`, {}, { preserveScroll: true })}
                                className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-primary/30 bg-primary/10 px-3 text-xs font-semibold text-primary hover:bg-primary/20"
                            >
                                <Send className="size-3.5" />
                                Mark KYC Sent
                            </button>
                        )}
                    </div>
                }
            />

            {/* FOCUSED STAGE PROGRESS HERO BANNER */}
            <div className="mb-6 rounded-2xl border border-border bg-card p-5 shadow-2xs">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2.5">
                            <span className="text-xs font-bold tracking-wider text-muted-foreground uppercase">
                                Active Stage ({currentStage ? `#${currentStage.order}` : '1'} of {checklistStages.length})
                            </span>
                            <span className="rounded-full bg-primary/15 px-3 py-0.5 text-xs font-bold text-primary">
                                {currentStage?.label ?? school.stage_label}
                            </span>
                            {school.overdue_stage_label && (
                                <span className="inline-flex items-center gap-1 rounded-full border border-destructive/25 bg-destructive/10 px-2.5 py-0.5 text-xs font-bold text-destructive">
                                    <AlertCircle className="size-3.5" />
                                    {school.overdue_stage_label}
                                </span>
                            )}
                        </div>
                        <div className="flex items-center gap-3">
                            <div className="h-2 w-48 overflow-hidden rounded-full bg-muted/60 sm:w-64">
                                <div
                                    className="h-full rounded-full bg-primary transition-all duration-500"
                                    style={{ width: `${school.progress_percent}%` }}
                                />
                            </div>
                            <span className="font-mono text-xs font-bold text-foreground">
                                {school.progress_percent}% Overall Complete
                            </span>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        <Link
                            href={`/crm/schools/${school.id}/checklist`}
                            className="inline-flex h-9 items-center gap-1.5 rounded-xl bg-primary px-3 text-xs font-semibold text-primary-foreground shadow-2xs hover:bg-primary/90"
                        >
                            Open Checklist
                            <ChevronRight className="size-3.5" />
                        </Link>
                        <button
                            type="button"
                            onClick={() => setShowRoadmap((v) => !v)}
                            className="inline-flex h-9 items-center gap-1 rounded-xl border border-input bg-card px-3 text-xs font-semibold text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            Pipeline Roadmap ({checklistStages.length})
                            <ChevronDown className={`size-3.5 transition-transform ${showRoadmap ? 'rotate-180' : ''}`} />
                        </button>
                    </div>
                </div>

                {/* Collapsible Pipeline Roadmap */}
                {showRoadmap && (
                    <div className="mt-4 border-t border-border pt-4">
                        <div className="grid gap-2 sm:grid-cols-2 md:grid-cols-4 lg:grid-cols-6">
                            {checklistStages.map((st) => {
                                const tone = st.is_done
                                    ? 'border-primary/30 bg-primary/10 text-primary'
                                    : st.has_overdue
                                      ? 'border-destructive/30 bg-destructive/10 text-destructive'
                                      : st.is_current
                                        ? 'border-primary bg-primary text-primary-foreground shadow-2xs'
                                        : 'border-border bg-muted/40 text-muted-foreground';

                                return (
                                    <button
                                        key={st.key}
                                        type="button"
                                        onClick={() => {
                                            router.visit(`/crm/schools/${school.id}/checklist`);
                                            setSelectedStageKey(st.key);
                                        }}
                                        className={`flex flex-col justify-between rounded-xl border p-2.5 text-left transition-all hover:shadow-xs ${tone}`}
                                    >
                                        <div className="flex items-center justify-between text-[11px] font-bold">
                                            <span>#{st.order}</span>
                                            {st.is_done ? (
                                                <CheckCircle2 className="size-3.5" />
                                            ) : (
                                                <span className="font-mono text-[10px]">
                                                    {st.completed}/{st.total}
                                                </span>
                                            )}
                                        </div>
                                        <div className="mt-1 truncate text-xs font-bold" title={st.label}>
                                            {st.label}
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>

            <ModuleSubnav items={subnavItems} className="flex lg:flex" />
            <FlashMessage />

            <div className="space-y-6">
                {/* ======================================================== */}
                {/* SECTION 1: OVERVIEW                                      */}
                {/* ======================================================== */}
                {section === 'overview' && (
                    <div className="space-y-6">
                        {/* Quick Action Widget: Next steps on current stage */}
                        {nextPendingTasks.length > 0 && (
                            <section className="overflow-hidden rounded-2xl border border-primary/20 bg-primary/5 p-5 shadow-2xs">
                                <div className="mb-3 flex items-center justify-between">
                                    <div className="flex items-center gap-2">
                                        <div className="flex size-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                                            ▶
                                        </div>
                                        <h3 className="text-sm font-bold text-foreground">
                                            Next Steps on Stage {currentStage?.order}: {currentStage?.label}
                                        </h3>
                                    </div>
                                    <Link
                                        href={`/crm/schools/${school.id}/checklist`}
                                        className="text-xs font-semibold text-primary hover:underline"
                                    >
                                        View Full Checklist ({currentStage?.total} tasks) →
                                    </Link>
                                </div>
                                <div className="space-y-2">
                                    {nextPendingTasks.map((t) => (
                                        <div
                                            key={t.id}
                                            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-3 shadow-2xs"
                                        >
                                            <div className="flex items-center gap-3">
                                                <button
                                                    type="button"
                                                    onClick={() => toggleTaskComplete(t.id)}
                                                    className="flex size-6 items-center justify-center rounded-full border-2 border-primary/40 text-transparent transition-all hover:border-primary hover:text-primary"
                                                    title="Mark task completed"
                                                >
                                                    <Check className="size-3.5" />
                                                </button>
                                                <div>
                                                    <span className="text-sm font-semibold text-foreground">
                                                        {t.title}
                                                    </span>
                                                    {t.group_name && (
                                                        <span className="ml-2 text-xs text-muted-foreground">
                                                            ({t.group_name})
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="flex items-center gap-3 text-xs text-muted-foreground">
                                                {t.assigned_to && (
                                                    <span className="inline-flex items-center gap-1 font-medium text-foreground">
                                                        <UserIcon className="size-3 text-muted-foreground" />
                                                        {t.assigned_to.name}
                                                    </span>
                                                )}
                                                {t.due_date_formatted && (
                                                    <span className={t.is_overdue ? 'font-bold text-destructive' : ''}>
                                                        Due {t.due_date_formatted}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </section>
                        )}

                        <div className="grid gap-6 lg:grid-cols-3">
                            {/* Card 1: School Identity & Contact */}
                            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                                <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                    <h2 className="text-sm font-bold text-foreground">School Profile & Contacts</h2>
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
                                    <Detail label="Primary Contact">{school.contact_name}</Detail>
                                    <Detail label="Contact Email">{school.contact_email}</Detail>
                                    <Detail label="Contact Phone">{school.contact_phone}</Detail>
                                    <div className="sm:col-span-2">
                                        <Detail label="Physical Address">{school.address}</Detail>
                                    </div>
                                </dl>
                            </section>

                            {/* Card 2: Bank & District Hierarchy */}
                            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                                <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                    <h2 className="text-sm font-bold text-foreground">Bank & District Partners</h2>
                                </header>
                                <dl className="grid gap-4 p-5 sm:grid-cols-2">
                                    <Detail label="Bank Branch Name">{school.bank_manager_branch_name}</Detail>
                                    <Detail label="Bank Manager Name">{school.bank_manager_name}</Detail>
                                    <div className="sm:col-span-2">
                                        <Detail label="Bank Manager Phone">{school.bank_manager_phone}</Detail>
                                    </div>
                                    <Detail label="District Name">{school.district_name}</Detail>
                                    <Detail label="District Manager Name">{school.district_manager_name}</Detail>
                                    <div className="sm:col-span-2">
                                        <Detail label="District Manager Phone">{school.district_manager_phone}</Detail>
                                    </div>
                                </dl>
                            </section>

                            {/* Card 3: Ownership & System Integrations */}
                            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                                <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                    <h2 className="text-sm font-bold text-foreground">Ownership & ERP Bridge</h2>
                                </header>
                                <dl className="grid gap-4 p-5 sm:grid-cols-2">
                                    <Detail label="Sales Owner">{school.sales_owner?.name}</Detail>
                                    <Detail label="Implementation Owner">{school.implementation_owner?.name}</Detail>
                                    <Detail label="KYC Status">
                                        <StatusBadge status={school.kyc_status} label={school.kyc_status.replace('_', ' ')} />
                                    </Detail>
                                    <Detail label="Campuses / Branches">{school.branches.length} campus(es)</Detail>
                                    <Detail label="CRM Customer">
                                        {school.customer ? (
                                            <Link
                                                href={`/crm/customers/${school.customer.id}`}
                                                className="text-primary hover:underline"
                                            >
                                                {school.customer.number}
                                            </Link>
                                        ) : null}
                                    </Detail>
                                    <Detail label="CRM Organization">
                                        {school.organization ? (
                                            <Link
                                                href={`/crm/organizations/${school.organization.id}`}
                                                className="text-primary hover:underline"
                                            >
                                                {school.organization.name}
                                            </Link>
                                        ) : null}
                                    </Detail>
                                </dl>
                            </section>
                        </div>
                    </div>
                )}

                {/* ======================================================== */}
                {/* SECTION 2: ONBOARDING CHECKLIST                          */}
                {/* ======================================================== */}
                {section === 'checklist' && (
                    <div className="space-y-5">
                        {/* Interactive Stage Picker & Controls */}
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-card p-3 shadow-2xs">
                            <div className="flex flex-wrap items-center gap-1.5 overflow-x-auto">
                                <button
                                    type="button"
                                    onClick={() => setSelectedStageKey('all')}
                                    className={`rounded-xl px-3 py-1.5 text-xs font-semibold transition-all ${
                                        selectedStageKey === 'all'
                                            ? 'bg-primary text-primary-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                    }`}
                                >
                                    All Stages ({checklistStages.length})
                                </button>
                                {checklistStages.map((st) => (
                                    <button
                                        key={st.key}
                                        type="button"
                                        onClick={() => setSelectedStageKey(st.key)}
                                        className={`inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition-all ${
                                            selectedStageKey === st.key
                                                ? 'bg-primary text-primary-foreground shadow-2xs'
                                                : st.is_done
                                                  ? 'text-primary hover:bg-primary/10'
                                                  : st.is_current
                                                    ? 'border border-primary/40 bg-primary/10 text-primary'
                                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                        }`}
                                    >
                                        {st.is_done && <Check className="size-3 text-primary" />}
                                        <span>#{st.order} {st.label}</span>
                                    </button>
                                ))}
                            </div>

                            <div className="flex items-center gap-3">
                                <label className="inline-flex cursor-pointer items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                    <input
                                        type="checkbox"
                                        checked={hideCompleted}
                                        onChange={(e) => setHideCompleted(e.target.checked)}
                                        className="size-3.5 rounded border-input"
                                    />
                                    Hide Done
                                </label>

                                {can.update && (
                                    <Button
                                        type="button"
                                        onClick={() => setShowAddChecklistModal(true)}
                                        className="h-8 text-xs"
                                    >
                                        <Plus className="size-3.5" />
                                        Add Task
                                    </Button>
                                )}
                            </div>
                        </div>

                        {/* Stage Task Lists */}
                        {filteredStages.map((stage) => {
                            const items = hideCompleted
                                ? stage.items.filter((i) => !i.is_completed)
                                : stage.items;

                            if (items.length === 0 && hideCompleted) return null;

                            return (
                                <section
                                    key={stage.key}
                                    className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs"
                                >
                                    <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                                        <div className="flex items-center gap-2.5">
                                            <span className="flex size-6 items-center justify-center rounded-full bg-primary/20 text-xs font-bold text-primary">
                                                {stage.order}
                                            </span>
                                            <h3 className="text-sm font-bold text-foreground">{stage.label}</h3>
                                            {stage.is_done ? (
                                                <span className="rounded-full border border-primary/30 bg-primary/10 px-2.5 py-0.5 text-xs font-bold text-primary">
                                                    Stage Complete
                                                </span>
                                            ) : stage.is_current ? (
                                                <span className="rounded-full bg-primary/15 px-2.5 py-0.5 text-xs font-bold text-primary">
                                                    In Progress
                                                </span>
                                            ) : null}
                                        </div>
                                        <span className="font-mono text-xs font-bold text-muted-foreground">
                                            {stage.completed}/{stage.total} Done
                                        </span>
                                    </header>

                                    <div className="divide-y divide-border">
                                        {items.map((item) => (
                                            <div
                                                key={item.id}
                                                className={`flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 transition-colors hover:bg-muted/20 ${
                                                    item.is_overdue ? 'bg-destructive/5' : ''
                                                }`}
                                            >
                                                {/* Left: 1-Click Checkbox & Title */}
                                                <div className="flex min-w-64 flex-1 items-center gap-3.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => toggleTaskComplete(item.id)}
                                                        disabled={!can.update}
                                                        className={`flex size-6 shrink-0 items-center justify-center rounded-full border-2 transition-all ${
                                                            item.is_completed
                                                                ? 'border-primary bg-primary text-primary-foreground'
                                                                : 'border-muted-foreground/40 text-transparent hover:border-primary hover:text-primary'
                                                        }`}
                                                        title={item.is_completed ? 'Click to mark pending' : 'Click to complete'}
                                                    >
                                                        <Check className="size-3.5" />
                                                    </button>
                                                    <div className="space-y-0.5">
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
                                                                <span className="rounded-full border border-destructive/25 bg-destructive/10 px-2 py-0.5 text-[10px] font-bold text-destructive">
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
                                                        {item.group_name && (
                                                            <div className="text-[11px] font-medium text-muted-foreground">
                                                                {item.group_name}
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>

                                                {/* Right: Assignee, Due Date & Edit */}
                                                <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                                                    {item.assigned_to ? (
                                                        <span className="inline-flex items-center gap-1 rounded-lg border border-border bg-card px-2.5 py-1 font-medium text-foreground">
                                                            <UserIcon className="size-3 text-muted-foreground" />
                                                            {item.assigned_to.name}
                                                        </span>
                                                    ) : (
                                                        can.update && (
                                                            <button
                                                                type="button"
                                                                onClick={() => openEditItem(item)}
                                                                className="rounded-lg border border-dashed border-input px-2.5 py-1 text-muted-foreground hover:border-primary hover:text-primary"
                                                            >
                                                                + Assign
                                                            </button>
                                                        )
                                                    )}

                                                    {item.due_date_formatted ? (
                                                        <span
                                                            className={`inline-flex items-center gap-1 rounded-lg border border-border bg-card px-2.5 py-1 font-medium ${
                                                                item.is_overdue ? 'border-destructive/30 bg-destructive/10 text-destructive' : 'text-foreground'
                                                            }`}
                                                        >
                                                            <Calendar className="size-3 text-muted-foreground" />
                                                            {item.due_date_formatted}
                                                        </span>
                                                    ) : (
                                                        can.update && (
                                                            <button
                                                                type="button"
                                                                onClick={() => openEditItem(item)}
                                                                className="rounded-lg border border-dashed border-input px-2.5 py-1 text-muted-foreground hover:border-primary hover:text-primary"
                                                            >
                                                                + Due Date
                                                            </button>
                                                        )
                                                    )}

                                                    {can.update && (
                                                        <button
                                                            type="button"
                                                            onClick={() => openEditItem(item)}
                                                            className="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                                            title="Edit Task Details"
                                                        >
                                                            <Pencil className="size-3.5" />
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            );
                        })}
                    </div>
                )}

                {/* ======================================================== */}
                {/* SECTION 3: CAMPUSES & KYC                                */}
                {/* ======================================================== */}
                {section === 'branches' && (
                    <div className="space-y-6">
                        {/* KYC Verification Card */}
                        <section className="overflow-hidden rounded-2xl border border-border bg-card p-5 shadow-2xs">
                            <div className="flex flex-wrap items-center justify-between gap-4">
                                <div className="space-y-1">
                                    <div className="flex items-center gap-2">
                                        <h2 className="text-sm font-bold text-foreground">KYC & Verification Status</h2>
                                        <StatusBadge status={school.kyc_status} label={school.kyc_status.replace('_', ' ')} />
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Track the school's KYC verification, bank merchant account, and campus confirmations.
                                    </p>
                                </div>

                                {can.update && (
                                    <div className="flex flex-wrap items-center gap-2">
                                        {school.kyc_status === 'not_sent' && (
                                            <Button
                                                type="button"
                                                onClick={() => router.post(`/crm/schools/${school.id}/kyc/send`, {}, { preserveScroll: true })}
                                                className="h-9 text-xs"
                                            >
                                                <Send className="size-3.5" /> Mark KYC Requested
                                            </Button>
                                        )}
                                        {school.kyc_status !== 'verified' && (
                                            <form onSubmit={submitVerifyKyc} className="flex items-center gap-2">
                                                <Input
                                                    value={kycVerifyForm.data.notes}
                                                    onChange={(e) => kycVerifyForm.setData('notes', e.target.value)}
                                                    placeholder="Verification notes..."
                                                    className="h-9 w-64 text-xs"
                                                />
                                                <Button type="submit" loading={kycVerifyForm.processing} className="h-9 text-xs">
                                                    <ShieldCheck className="size-3.5" /> Verify KYC
                                                </Button>
                                            </form>
                                        )}
                                    </div>
                                )}
                            </div>
                        </section>

                        {/* School Campuses Table */}
                        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                            <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                <div>
                                    <h2 className="text-sm font-bold text-foreground">
                                        Campuses & Branches ({school.branches.length})
                                    </h2>
                                    <p className="text-xs text-muted-foreground">
                                        Total student count: <span className="font-bold text-foreground">{school.total_student_count.toLocaleString()}</span>
                                    </p>
                                </div>
                                {can.update && (
                                    <Button
                                        type="button"
                                        onClick={() => setShowAddBranchModal(true)}
                                        className="h-8 text-xs"
                                    >
                                        <Plus className="size-3.5" /> Add Campus
                                    </Button>
                                )}
                            </header>

                            <div className="p-5">
                                {school.branches.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">No campuses or branches registered yet.</p>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-sm">
                                            <thead>
                                                <tr className="border-b border-border text-xs font-bold text-muted-foreground uppercase">
                                                    <th className="pb-2.5">Campus Name</th>
                                                    <th className="pb-2.5">Location / Address</th>
                                                    <th className="pb-2.5">Contact Person</th>
                                                    <th className="pb-2.5">Grades</th>
                                                    <th className="pb-2.5 text-right">Students</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-border">
                                                {school.branches.map((b) => (
                                                    <tr key={b.id} className="hover:bg-muted/20">
                                                        <td className="py-3 font-semibold text-foreground">
                                                            {b.name}
                                                            {b.is_main && (
                                                                <span className="ml-2 rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-bold text-primary">
                                                                    Main Campus
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="py-3 text-muted-foreground">{b.address || '—'}</td>
                                                        <td className="py-3 text-muted-foreground">
                                                            {b.contact_name ? `${b.contact_name} (${b.contact_phone || '—'})` : '—'}
                                                        </td>
                                                        <td className="py-3 text-muted-foreground">
                                                            {b.grade_from || b.grade_to ? `${b.grade_from ?? '?'} – ${b.grade_to ?? '?'}` : '—'}
                                                        </td>
                                                        <td className="py-3 text-right font-mono font-bold text-foreground">
                                                            {b.student_count.toLocaleString()}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        </section>
                    </div>
                )}

                {/* ======================================================== */}
                {/* SECTION 4: KYC DOCUMENTS                                 */}
                {/* ======================================================== */}
                {section === 'documents' && (
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-bold text-foreground">Required KYC Documents</h2>
                                <p className="text-xs text-muted-foreground">
                                    Compliance documents received: <span className="font-bold text-foreground">{receivedDocsCount}/{activeDocuments.length}</span>
                                </p>
                            </div>
                        </header>
                        <div className="divide-y divide-border p-5">
                            {visibleDocuments.map((req) => (
                                <div key={req.category_id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div className="flex items-center gap-3">
                                        <div
                                            className={`flex size-8 items-center justify-center rounded-xl ${
                                                req.is_received
                                                    ? 'border border-primary/25 bg-primary/10 text-primary'
                                                    : 'bg-muted text-muted-foreground'
                                            }`}
                                        >
                                            <FileText className="size-4" />
                                        </div>
                                        <div>
                                            <div className="font-semibold text-foreground">{req.name}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {req.document ? (
                                                    <span>Uploaded by {req.document.uploaded_by} on {req.document.uploaded_at?.slice(0, 10)}</span>
                                                ) : (
                                                    <span className="text-muted-foreground">Awaiting upload</span>
                                                )}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-2">
                                        {req.document ? (
                                            <>
                                                <a
                                                    href={req.document.download_url}
                                                    className="inline-flex h-8 items-center gap-1 rounded-lg border border-input bg-card px-2.5 text-xs font-semibold text-foreground hover:bg-muted"
                                                >
                                                    <Download className="size-3.5" /> Download
                                                </a>
                                                {can.update && (
                                                    <button
                                                        type="button"
                                                        onClick={() => deleteRequiredDocument(req.document!.id)}
                                                        className="rounded-lg p-1.5 text-muted-foreground hover:text-destructive"
                                                        title="Delete document"
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </button>
                                                )}
                                            </>
                                        ) : (
                                            can.update && (
                                                <label className="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-primary/30 bg-primary/10 px-3 text-xs font-semibold text-primary hover:bg-primary/20">
                                                    <Upload className="size-3.5" />
                                                    Upload
                                                    <input
                                                        type="file"
                                                        className="hidden"
                                                        onChange={(e) => uploadRequiredDocument(req.category_id, e.target.files?.[0] || null)}
                                                    />
                                                </label>
                                            )
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                {/* ======================================================== */}
                {/* SECTION 5: SUPPORT TICKETS                               */}
                {/* ======================================================== */}
                {section === 'tickets' && (
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-bold text-foreground">Support & Operational Tickets</h2>
                                <p className="text-xs text-muted-foreground">
                                    Tickets linked to Customer {school.customer?.number ?? school.name}.
                                </p>
                            </div>
                            {school.customer && (
                                <ButtonLink href={`/crm/tickets/create?customer_id=${school.customer.id}`}>
                                    <Plus className="size-4" /> New Ticket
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
                                                <StatusBadge status={t.priority} label={t.priority} />
                                                <StatusBadge status={t.status} label={t.status} />
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </section>
                )}

                {/* ======================================================== */}
                {/* SECTION 6: ACTIVITIES & MEETINGS                         */}
                {/* ======================================================== */}
                {section === 'activities' && (
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-bold text-foreground">Activities & Kickoff Meetings</h2>
                                <p className="text-xs text-muted-foreground">
                                    Logged calls, training sessions, and school kickoff meetings.
                                </p>
                            </div>
                            {school.customer && (
                                <ButtonLink
                                    href={`/crm/activities/create?type=meeting&related_type=customer&related_id=${school.customer.id}`}
                                >
                                    <Plus className="size-4" /> Schedule Meeting
                                </ButtonLink>
                            )}
                        </header>
                        <div className="p-5">
                            {activities.length === 0 ? (
                                <p className="text-sm text-muted-foreground">No activities recorded yet.</p>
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
                                                </div>
                                                {a.body && <p className="mt-1 text-xs text-muted-foreground">{a.body}</p>}
                                            </div>
                                            <StatusBadge status={a.status} label={a.status} />
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </section>
                )}
            </div>

            {/* ======================================================== */}
            {/* MODAL: EDIT TASK DETAILS (ASSIGNEE & DUE DATE)           */}
            {/* ======================================================== */}
            {editingItem && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-xs">
                    <div className="w-full max-w-md rounded-2xl border border-border bg-card p-5 shadow-xl">
                        <div className="mb-4 flex items-center justify-between border-b border-border pb-3">
                            <h3 className="text-sm font-bold text-foreground">Task Details & Assignment</h3>
                            <button
                                type="button"
                                onClick={() => setEditingItem(null)}
                                className="rounded-lg p-1 text-muted-foreground hover:bg-muted"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                        <form onSubmit={submitEditItem} className="space-y-4">
                            <div className="text-xs font-semibold text-foreground">
                                {editingItem.title}
                            </div>
                            <FormField label="Assigned Employee" htmlFor="edit_assignee">
                                <Select
                                    id="edit_assignee"
                                    value={editItemForm.data.assigned_to_user_id}
                                    onChange={(e) => editItemForm.setData('assigned_to_user_id', e.target.value)}
                                >
                                    <option value="">Unassigned</option>
                                    {users.map((u) => (
                                        <option key={u.id} value={u.id}>
                                            {u.name}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Due Date" htmlFor="edit_due_date">
                                <Input
                                    id="edit_due_date"
                                    type="date"
                                    value={editItemForm.data.due_date}
                                    onChange={(e) => editItemForm.setData('due_date', e.target.value)}
                                />
                            </FormField>
                            <FormField label="Remind Days Before" htmlFor="edit_remind">
                                <Input
                                    id="edit_remind"
                                    type="number"
                                    min={0}
                                    max={60}
                                    value={editItemForm.data.remind_days_before}
                                    onChange={(e) => editItemForm.setData('remind_days_before', Number(e.target.value))}
                                />
                            </FormField>
                            <div className="flex justify-end gap-2 pt-2">
                                <Button type="button" variant="outline" onClick={() => setEditingItem(null)}>
                                    Cancel
                                </Button>
                                <Button type="submit" loading={editItemForm.processing}>
                                    Save Task
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* ======================================================== */}
            {/* MODAL: ADD CUSTOM TASK TO SCHOOL                         */}
            {/* ======================================================== */}
            {showAddChecklistModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-xs">
                    <div className="w-full max-w-lg rounded-2xl border border-border bg-card p-5 shadow-xl">
                        <div className="mb-4 flex items-center justify-between border-b border-border pb-3">
                            <h3 className="text-sm font-bold text-foreground">Add Custom Task to {school.name}</h3>
                            <button
                                type="button"
                                onClick={() => setShowAddChecklistModal(false)}
                                className="rounded-lg p-1 text-muted-foreground hover:bg-muted"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                        <form onSubmit={submitChecklistItem} className="space-y-4">
                            <FormField label="Stage Category" htmlFor="modal_chk_stage" required>
                                <Select
                                    id="modal_chk_stage"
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
                            <FormField label="Task Title" htmlFor="modal_chk_title" error={newChecklistForm.errors.title} required>
                                <Input
                                    id="modal_chk_title"
                                    value={newChecklistForm.data.title}
                                    onChange={(e) => newChecklistForm.setData('title', e.target.value)}
                                    placeholder="e.g. Schedule school board introduction call"
                                />
                            </FormField>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField label="Assign To" htmlFor="modal_chk_assignee">
                                    <Select
                                        id="modal_chk_assignee"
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
                                <FormField label="Due Date" htmlFor="modal_chk_due">
                                    <Input
                                        id="modal_chk_due"
                                        type="date"
                                        value={newChecklistForm.data.due_date}
                                        onChange={(e) => newChecklistForm.setData('due_date', e.target.value)}
                                    />
                                </FormField>
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <Button type="button" variant="outline" onClick={() => setShowAddChecklistModal(false)}>
                                    Cancel
                                </Button>
                                <Button type="submit" loading={newChecklistForm.processing}>
                                    Add Task
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* ======================================================== */}
            {/* MODAL: ADD CAMPUS / BRANCH                               */}
            {/* ======================================================== */}
            {showAddBranchModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-xs">
                    <div className="w-full max-w-lg rounded-2xl border border-border bg-card p-5 shadow-xl">
                        <div className="mb-4 flex items-center justify-between border-b border-border pb-3">
                            <h3 className="text-sm font-bold text-foreground">Add New Campus / Branch</h3>
                            <button
                                type="button"
                                onClick={() => setShowAddBranchModal(false)}
                                className="rounded-lg p-1 text-muted-foreground hover:bg-muted"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                        <form onSubmit={submitBranch} className="space-y-4">
                            <FormField label="Campus / Branch Name" htmlFor="b_name" error={branchForm.errors.name} required>
                                <Input
                                    id="b_name"
                                    value={branchForm.data.name}
                                    onChange={(e) => branchForm.setData('name', e.target.value)}
                                    placeholder="e.g. Bole High School Campus"
                                />
                            </FormField>
                            <FormField label="Location / Address" htmlFor="b_addr">
                                <Input
                                    id="b_addr"
                                    value={branchForm.data.address}
                                    onChange={(e) => branchForm.setData('address', e.target.value)}
                                    placeholder="Street / City / Sub-City"
                                />
                            </FormField>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField label="Contact Person" htmlFor="b_cname">
                                    <Input
                                        id="b_cname"
                                        value={branchForm.data.contact_name}
                                        onChange={(e) => branchForm.setData('contact_name', e.target.value)}
                                    />
                                </FormField>
                                <FormField label="Contact Phone" htmlFor="b_cphone">
                                    <Input
                                        id="b_cphone"
                                        value={branchForm.data.contact_phone}
                                        onChange={(e) => branchForm.setData('contact_phone', e.target.value)}
                                    />
                                </FormField>
                            </div>
                            <FormField label="Student Count" htmlFor="b_students">
                                <Input
                                    id="b_students"
                                    type="number"
                                    min={0}
                                    value={branchForm.data.student_count}
                                    onChange={(e) => branchForm.setData('student_count', e.target.value)}
                                />
                            </FormField>
                            <div className="flex justify-end gap-2 pt-2">
                                <Button type="button" variant="outline" onClick={() => setShowAddBranchModal(false)}>
                                    Cancel
                                </Button>
                                <Button type="submit" loading={branchForm.processing}>
                                    Save Campus
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </>
    );
}

SchoolShowPage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
