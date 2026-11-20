import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    Calendar,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    Download,
    ExternalLink,
    FileText,
    MapPin,
    Paperclip,
    Pencil,
    Phone,
    Plus,
    Send,
    ShieldCheck,
    SkipForward,
    Ticket as TicketIcon,
    Trash2,
    Upload,
    User as UserIcon,
    Video,
    X,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav, { type SubnavItem } from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import { SearchableSelect } from '../../../components/common/searchable-select';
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
    completed_at_formatted: string | null;
    completed_by: string | null;
    skipped_at: string | null;
    skipped_at_formatted: string | null;
    skipped_by: string | null;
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
    ends_at?: string | null;
    duration_minutes?: number | null;
    meeting_mode?: string | null;
    meeting_url?: string | null;
    location?: string | null;
    cancellation_reason?: string | null;
    cancelled_at?: string | null;
    completed_at: string | null;
    owner: string | null;
    assigned_to: string | null;
    host_meeting: {
        id: number;
        meeting_number: string;
        title: string;
        status: string;
        attachments_count?: number;
        attachments?: { id: number; title: string; original_name: string; size: number }[];
    } | null;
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

/* ------------------------------------------------------------------ */
/* Page-local building blocks. Shared components are used untouched.   */
/* ------------------------------------------------------------------ */

const iconBtn = 'inline-grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground';
const ghostChip =
    'inline-flex items-center gap-1 rounded-lg border border-dashed border-input px-2.5 py-1 text-xs text-muted-foreground transition-colors hover:border-primary hover:text-primary';

function Detail({ label, children }: { label: string; children?: ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 truncate text-sm font-medium text-foreground">
                {children || <span className="font-normal text-muted-foreground">Not set</span>}
            </dd>
        </div>
    );
}

function Card({
    title,
    description,
    action,
    children,
    flush = false,
}: {
    title: string;
    description?: ReactNode;
    action?: ReactNode;
    children: ReactNode;
    flush?: boolean;
}) {
    return (
        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 px-5 py-4">
                <div>
                    <h2 className="text-sm font-semibold text-foreground">{title}</h2>
                    {description && <p className="mt-0.5 text-xs text-muted-foreground">{description}</p>}
                </div>
                {action}
            </header>
            <div className={flush ? '' : 'p-5'}>{children}</div>
        </section>
    );
}

function Modal({ title, onClose, size = 'md', children }: { title: string; onClose: () => void; size?: 'md' | 'lg'; children: ReactNode }) {
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-xs" role="dialog" aria-modal="true" aria-label={title}>
            <div className={`w-full ${size === 'lg' ? 'max-w-lg' : 'max-w-md'} rounded-2xl border border-border bg-card p-6 shadow-xl`}>
                <div className="mb-5 flex items-center justify-between">
                    <h3 className="text-base font-semibold text-foreground">{title}</h3>
                    <button type="button" onClick={onClose} className={iconBtn} aria-label="Close">
                        <X className="size-4" />
                    </button>
                </div>
                {children}
            </div>
        </div>
    );
}

function EmptyNote({ children }: { children: ReactNode }) {
    return <p className="py-6 text-center text-sm text-muted-foreground">{children}</p>;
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

    const activeDocuments = requiredDocuments.filter((d) => d.is_active);
    const visibleDocuments = activeDocuments.length > 0 ? activeDocuments : requiredDocuments;
    const receivedDocsCount = activeDocuments.filter((d) => d.is_received).length;

    const currentStage = checklistStages.find((s) => s.is_current) || checklistStages.find((s) => !s.is_done) || checklistStages[0];
    const maxAllowedOrder = currentStage?.key === 'kyc_verification'
        ? (currentStage?.order ?? 1) + 1
        : (currentStage?.order ?? 1);
    const reachedStages = checklistStages.filter((s) => s.order <= maxAllowedOrder || s.is_done);

    const [uploadingCategoryId, setUploadingCategoryId] = useState<number | null>(null);
    const [showRoadmap, setShowRoadmap] = useState(false);
    const [selectedStageKey, setSelectedStageKey] = useState<string>(() => currentStage?.key ?? 'all');
    const [hideCompleted, setHideCompleted] = useState(false);
    const [editingItem, setEditingItem] = useState<ChecklistItemRow | null>(null);
    const [showAddChecklistModal, setShowAddChecklistModal] = useState(false);
    const [showAddBranchModal, setShowAddBranchModal] = useState(false);

    const activeStageKey = reachedStages.some((s) => s.key === selectedStageKey)
        ? selectedStageKey
        : (selectedStageKey === 'all' ? 'all' : (currentStage?.key ?? 'all'));

    const filteredStages = reachedStages.filter((s) => {
        if (activeStageKey === 'all') return true;
        return s.key === activeStageKey;
    });

    const editItemForm = useForm({
        assigned_to_user_id: '',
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

    function updateTaskStatus(itemId: number, status: string) {
        if (!can.update) return;
        router.patch(`/crm/schools/${school.id}/checklist/${itemId}`, { status }, { preserveScroll: true });
    }

    function openEditItem(item: ChecklistItemRow) {
        if (item.status === 'completed') return;
        setEditingItem(item);
        editItemForm.setData({
            assigned_to_user_id: item.assigned_to_user_id ? String(item.assigned_to_user_id) : '',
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
                            <ButtonLink href={`/crm/tickets/create?customer_id=${school.customer.id}`} variant="outline">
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

            {/* Onboarding progress: one calm strip, details on demand */}
            <div className="mb-6 rounded-2xl border border-border bg-card p-5 shadow-2xs">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Stage {currentStage?.order ?? 1} of {checklistStages.length}
                        </p>
                        <div className="mt-0.5 flex flex-wrap items-center gap-3">
                            <h2 className="text-lg font-semibold text-foreground">{currentStage?.label ?? school.stage_label}</h2>
                            {school.overdue_stage_label && (
                                <span className="inline-flex items-center gap-1 text-xs font-medium text-destructive">
                                    <AlertCircle className="size-3.5" />
                                    {school.overdue_stage_label}
                                </span>
                            )}
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-4">
                        <div className="text-right">
                            <div className="text-2xl font-semibold leading-none text-foreground">{school.progress_percent}%</div>
                            <div className="mt-1 text-xs text-muted-foreground">complete</div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Link
                                href={`/crm/schools/${school.id}/checklist`}
                                className="inline-flex h-9 items-center gap-1 rounded-xl bg-primary px-3.5 text-xs font-semibold text-primary-foreground shadow-2xs hover:bg-primary/90"
                            >
                                Open checklist
                                <ChevronRight className="size-3.5" />
                            </Link>
                            <button
                                type="button"
                                onClick={() => setShowRoadmap((v) => !v)}
                                aria-expanded={showRoadmap}
                                className="inline-flex h-9 items-center gap-1 rounded-xl px-3 text-xs font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                            >
                                All stages
                                <ChevronDown className={`size-3.5 transition-transform ${showRoadmap ? 'rotate-180' : ''}`} />
                            </button>
                        </div>
                    </div>
                </div>

                <div className="mt-4 flex gap-1" role="img" aria-label={`${school.progress_percent}% of onboarding complete`}>
                    {checklistStages.map((st) => (
                        <span
                            key={st.key}
                            title={`${st.order}. ${st.label}`}
                            className={`h-1.5 flex-1 rounded-full ${st.is_done ? 'bg-primary' : st.has_overdue ? 'bg-destructive/60' : st.is_current ? 'bg-primary/45' : 'bg-muted'
                                }`}
                        />
                    ))}
                </div>

                {showRoadmap && (
                    <ol className="mt-5 grid gap-1 sm:grid-cols-2 lg:grid-cols-3">
                        {checklistStages.map((st) => {
                            const isReached = reachedStages.some((rs) => rs.key === st.key);

                            return (
                                <li key={st.key}>
                                    <button
                                        type="button"
                                        disabled={!isReached}
                                        onClick={() => {
                                            router.visit(`/crm/schools/${school.id}/checklist`);
                                            setSelectedStageKey(st.key);
                                        }}
                                        className={`flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left transition-colors ${
                                            isReached ? 'hover:bg-muted/60' : 'cursor-not-allowed opacity-40'
                                        }`}
                                    >
                                        <span
                                            className={`grid size-6 shrink-0 place-items-center rounded-full text-xs font-semibold ${
                                                st.is_done
                                                    ? 'bg-primary text-primary-foreground'
                                                    : st.is_current
                                                        ? 'bg-card text-primary ring-2 ring-primary shadow-xs'
                                                        : 'border border-dashed border-muted-foreground/40 bg-transparent text-muted-foreground'
                                            }`}
                                        >
                                            {st.is_done ? <Check className="size-3.5" /> : st.order}
                                        </span>
                                        <span className={`min-w-0 flex-1 truncate text-sm ${st.is_current ? 'font-semibold text-foreground' : 'text-foreground/80'}`}>
                                            {st.label}
                                        </span>
                                        <span className={`text-xs ${st.has_overdue ? 'font-medium text-destructive' : 'text-muted-foreground'}`}>
                                            {st.completed}/{st.total}
                                        </span>
                                    </button>
                                </li>
                            );
                        })}
                    </ol>
                )}
            </div>

            <ModuleSubnav items={subnavItems} className="flex lg:flex" />
            <FlashMessage />

            <div className="space-y-6">
                {/* ============================ OVERVIEW ============================ */}
                {section === 'overview' && (
                    <div className="space-y-6">
                        {nextPendingTasks.length > 0 && (
                            <Card
                                title={`Next steps: ${currentStage?.label}`}
                                description={`${nextPendingTasks.length} of ${currentStage?.total} tasks still open in this stage`}
                                action={
                                    <Link href={`/crm/schools/${school.id}/checklist`} className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline">
                                        View full checklist
                                        <ChevronRight className="size-3.5" />
                                    </Link>
                                }
                                flush
                            >
                                <ul className="divide-y divide-border/70">
                                    {nextPendingTasks.map((t) => (
                                        <li key={t.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                                            <div className="flex min-w-0 items-center gap-3">
                                                <button
                                                    type="button"
                                                    onClick={() => toggleTaskComplete(t.id)}
                                                    disabled={!can.update || t.status === 'completed'}
                                                    className={`grid size-6 shrink-0 place-items-center rounded-full border-2 transition-colors ${
                                                        t.status === 'completed'
                                                            ? 'border-primary bg-primary text-primary-foreground cursor-not-allowed opacity-90'
                                                            : 'border-muted-foreground/40 text-transparent hover:border-primary hover:text-primary'
                                                    }`}
                                                    title={t.status === 'completed' ? 'Completed (locked)' : 'Mark task completed'}
                                                    aria-label={`Mark "${t.title}" completed`}
                                                >
                                                    <Check className="size-3.5" />
                                                </button>
                                                <div className="min-w-0">
                                                    <span className="text-sm font-medium text-foreground">{t.title}</span>
                                                    {t.group_name && <span className="ml-2 text-xs text-muted-foreground">{t.group_name}</span>}
                                                </div>
                                            </div>
                                            <div className="flex items-center gap-3 text-xs text-muted-foreground">
                                                {t.task && (
                                                    <Link
                                                        href={`/tasks/${t.task.id}`}
                                                        className="inline-flex items-center gap-1 rounded-md border border-primary/20 bg-primary/10 px-1.5 py-0.5 font-semibold text-primary hover:bg-primary/20 transition-colors"
                                                        title={`Operational task ${t.task.task_number}`}
                                                    >
                                                        {t.task.task_number}
                                                        <ExternalLink className="size-3" />
                                                    </Link>
                                                )}
                                                {t.assigned_to && (
                                                    <span className="inline-flex items-center gap-1">
                                                        <UserIcon className="size-3.5" />
                                                        {t.assigned_to.name}
                                                    </span>
                                                )}
                                                {t.due_date_formatted && (
                                                    <span className={t.is_overdue ? 'font-medium text-destructive' : ''}>Due {t.due_date_formatted}</span>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </Card>
                        )}

                        <div className="grid gap-6 lg:grid-cols-3">
                            <Card title="School profile">
                                <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                                    <Detail label="School number">{school.number}</Detail>
                                    <Detail label="School code">{school.code}</Detail>
                                    <Detail label="School type">{school.school_type?.name}</Detail>
                                    <Detail label="Lead source">{school.lead_source?.name}</Detail>
                                    <Detail label="Total students">{school.total_student_count.toLocaleString()}</Detail>
                                    <Detail label="Grade range">
                                        {school.grade_from || school.grade_to ? `${school.grade_from ?? '?'} – ${school.grade_to ?? '?'}` : null}
                                    </Detail>
                                    <Detail label="Primary contact">{school.contact_name}</Detail>
                                    <Detail label="Contact phone">{school.contact_phone}</Detail>
                                    <div className="sm:col-span-2">
                                        <Detail label="Contact email">{school.contact_email}</Detail>
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Detail label="Address">{school.address}</Detail>
                                    </div>
                                </dl>
                            </Card>

                            <Card title="Bank and district partners">
                                <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                                    <Detail label="Bank branch">{school.bank_manager_branch_name}</Detail>
                                    <Detail label="Bank manager">{school.bank_manager_name}</Detail>
                                    <div className="sm:col-span-2">
                                        <Detail label="Bank manager phone">{school.bank_manager_phone}</Detail>
                                    </div>
                                    <Detail label="District">{school.district_name}</Detail>
                                    <Detail label="District manager">{school.district_manager_name}</Detail>
                                    <div className="sm:col-span-2">
                                        <Detail label="District manager phone">{school.district_manager_phone}</Detail>
                                    </div>
                                </dl>
                            </Card>

                            <Card title="Ownership and links">
                                <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                                    <Detail label="Sales owner">{school.sales_owner?.name}</Detail>
                                    <Detail label="Implementation owner">{school.implementation_owner?.name}</Detail>
                                    <Detail label="KYC status">
                                        <StatusBadge status={school.kyc_status} label={school.kyc_status.replace('_', ' ')} />
                                    </Detail>
                                    <Detail label="Campuses">
                                        {school.branches.length} {school.branches.length === 1 ? 'campus' : 'campuses'}
                                    </Detail>
                                    <Detail label="CRM customer">
                                        {school.customer ? (
                                            <Link href={`/crm/customers/${school.customer.id}`} className="text-primary hover:underline">
                                                {school.customer.number}
                                            </Link>
                                        ) : null}
                                    </Detail>
                                    <Detail label="CRM organization">
                                        {school.organization ? (
                                            <Link href={`/crm/organizations/${school.organization.id}`} className="text-primary hover:underline">
                                                {school.organization.name}
                                            </Link>
                                        ) : null}
                                    </Detail>
                                </dl>
                            </Card>
                        </div>
                    </div>
                )}

                {/* ============================ CHECKLIST ============================ */}
                {section === 'checklist' && (
                    <div className="space-y-5">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex max-w-full gap-1 overflow-x-auto rounded-xl bg-muted/60 p-1">
                                {[
                                    { key: 'all', label: `All (${reachedStages.length})` },
                                    ...reachedStages.map((st) => ({
                                        key: st.key,
                                        label: `${st.order}. ${st.label}`,
                                        done: st.is_done,
                                    })),
                                ].map((tab) => (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => setSelectedStageKey(tab.key)}
                                        className={`inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition-colors ${
                                            activeStageKey === tab.key
                                                ? 'bg-card text-foreground shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground'
                                        }`}
                                    >
                                        {'done' in tab && tab.done && <Check className="size-3 text-primary" />}
                                        {tab.label}
                                    </button>
                                ))}
                            </div>

                            <div className="flex items-center gap-4">
                                <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-muted-foreground">
                                    <input
                                        type="checkbox"
                                        checked={hideCompleted}
                                        onChange={(e) => setHideCompleted(e.target.checked)}
                                        className="size-3.5 rounded border-input"
                                    />
                                    Hide completed
                                </label>
                                {can.update && (
                                    <Button type="button" onClick={() => setShowAddChecklistModal(true)} className="h-8 text-xs">
                                        <Plus className="size-3.5" />
                                        Add task
                                    </Button>
                                )}
                            </div>
                        </div>

                        {filteredStages.map((stage) => {
                            const items = hideCompleted ? stage.items.filter((i) => !i.is_completed) : stage.items;

                            if (items.length === 0 && hideCompleted) return null;

                            return (
                                <section key={stage.key} className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                                    <header className="flex items-center justify-between gap-3 border-b border-border/70 px-5 py-4">
                                        <div className="flex items-center gap-3">
                                            <span
                                                className={`grid size-7 place-items-center rounded-full text-xs font-semibold ${stage.is_done ? 'bg-primary text-primary-foreground' : 'bg-primary/10 text-primary'
                                                    }`}
                                            >
                                                {stage.is_done ? <CheckCircle2 className="size-4" /> : stage.order}
                                            </span>
                                            <div>
                                                <h3 className="text-sm font-semibold text-foreground">{stage.label}</h3>
                                                {(stage.is_done || stage.is_current) && (
                                                    <p className="text-xs text-muted-foreground">{stage.is_done ? 'Stage complete' : 'In progress'}</p>
                                                )}
                                            </div>
                                        </div>
                                        <span className="text-xs text-muted-foreground">
                                            {stage.completed} of {stage.total} done
                                        </span>
                                    </header>

                                    <ul className="divide-y divide-border/70">
                                        {items.map((item) => (
                                            <li
                                                key={item.id}
                                                className={`group flex flex-wrap items-center justify-between gap-3 px-5 py-3 transition-colors ${
                                                    item.is_overdue
                                                        ? item.status === 'completed'
                                                            ? 'border-l-4 border-l-destructive/70 bg-destructive/10 hover:bg-destructive/15'
                                                            : 'border-l-4 border-l-destructive bg-destructive/15 hover:bg-destructive/20 text-destructive-foreground'
                                                        : 'hover:bg-muted/30'
                                                }`}
                                            >
                                                <div className="flex min-w-64 flex-1 items-center gap-3.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => toggleTaskComplete(item.id)}
                                                        disabled={!can.update || item.status === 'completed'}
                                                        className={`grid size-6 shrink-0 place-items-center rounded-full border-2 transition-colors ${
                                                            item.status === 'completed'
                                                                ? 'border-primary bg-primary text-primary-foreground cursor-not-allowed opacity-90'
                                                                : item.status === 'skipped'
                                                                    ? 'border-amber-500 bg-amber-500/15 text-amber-600 dark:text-amber-400 hover:border-amber-600'
                                                                    : 'border-muted-foreground/40 text-transparent hover:border-primary hover:text-primary'
                                                        }`}
                                                        title={
                                                            item.status === 'completed'
                                                                ? 'Completed (locked)'
                                                                : item.status === 'skipped'
                                                                    ? 'Skipped (click to mark complete)'
                                                                    : 'Mark complete'
                                                        }
                                                        aria-label={item.status === 'completed' ? `Completed "${item.title}"` : `Mark "${item.title}" complete`}
                                                    >
                                                        <Check className="size-3.5" />
                                                    </button>
                                                    <div className="min-w-0">
                                                        <div className="flex flex-wrap items-center gap-x-2.5 gap-y-0.5">
                                                            <span
                                                                className={`text-sm font-medium ${
                                                                    item.status === 'completed'
                                                                        ? 'text-muted-foreground line-through'
                                                                        : item.status === 'skipped'
                                                                            ? 'text-muted-foreground italic'
                                                                            : 'text-foreground'
                                                                }`}
                                                            >
                                                                {item.title}
                                                            </span>
                                                            {item.status === 'skipped' && (
                                                                <span className="rounded-md border border-amber-500/30 bg-amber-500/10 px-1.5 py-0.5 text-2xs font-semibold text-amber-700 dark:text-amber-300">
                                                                    Skipped
                                                                </span>
                                                            )}
                                                            {item.is_overdue && (
                                                                <span className="rounded-md border border-destructive/30 bg-destructive/20 px-1.5 py-0.5 text-2xs font-bold text-destructive">
                                                                    {item.status === 'completed'
                                                                        ? 'Completed Overdue'
                                                                        : item.status === 'skipped'
                                                                            ? 'Skipped Overdue'
                                                                            : 'Overdue'}
                                                                </span>
                                                            )}
                                                            {item.task && (
                                                                <Link
                                                                    href={`/tasks/${item.task.id}`}
                                                                    className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                                                >
                                                                    {item.task.task_number}
                                                                    <ExternalLink className="size-3" />
                                                                </Link>
                                                            )}
                                                        </div>
                                                        <div className="flex flex-wrap items-center gap-x-3 gap-y-0.5 mt-0.5 text-xs text-muted-foreground">
                                                            {item.group_name && <span>{item.group_name}</span>}
                                                            {item.status === 'completed' && (item.completed_at_formatted || item.completed_by) && (
                                                                <span className={`inline-flex items-center gap-1 font-medium ${item.is_overdue ? 'text-destructive font-semibold' : 'text-emerald-700 dark:text-emerald-400'}`}>
                                                                    <CheckCircle2 className="size-3 shrink-0" />
                                                                    Completed{item.completed_at_formatted ? ` on ${item.completed_at_formatted}` : ''}{item.completed_by ? ` by ${item.completed_by}` : ''}
                                                                    {item.is_overdue && <span className="ml-1 rounded bg-destructive/15 px-1 py-0.2 text-2xs font-bold text-destructive">LATE</span>}
                                                                </span>
                                                            )}
                                                            {item.status === 'skipped' && (item.skipped_at_formatted || item.skipped_by || item.completed_at_formatted || item.completed_by) && (
                                                                <span className={`inline-flex items-center gap-1 font-medium ${item.is_overdue ? 'text-destructive font-semibold' : 'text-amber-700 dark:text-amber-400'}`}>
                                                                    <SkipForward className="size-3 shrink-0" />
                                                                    Skipped{item.skipped_at_formatted || item.completed_at_formatted ? ` on ${item.skipped_at_formatted ?? item.completed_at_formatted}` : ''}{item.skipped_by || item.completed_by ? ` by ${item.skipped_by ?? item.completed_by}` : ''}
                                                                    {item.is_overdue && <span className="ml-1 rounded bg-destructive/15 px-1 py-0.2 text-2xs font-bold text-destructive">LATE</span>}
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>
                                                </div>

                                                <div className="flex flex-wrap items-center gap-3 text-xs">
                                                    {item.task && (
                                                        <Link
                                                            href={`/tasks/${item.task.id}`}
                                                            className="inline-flex items-center gap-1 rounded-lg border border-primary/30 bg-primary/10 px-2 py-1 text-xs font-semibold text-primary hover:bg-primary/20 transition-colors"
                                                            title={`Associated operational task: ${item.task.task_number} (${item.task.status})`}
                                                        >
                                                            <span>{item.task.task_number}</span>
                                                            <ExternalLink className="size-3" />
                                                        </Link>
                                                    )}

                                                    {item.assigned_to ? (
                                                        <span className="inline-flex items-center gap-1.5 text-foreground">
                                                            <UserIcon className="size-3.5 text-muted-foreground" />
                                                            {item.assigned_to.name}
                                                        </span>
                                                    ) : (
                                                        can.update && item.status !== 'completed' && (
                                                            <button type="button" onClick={() => openEditItem(item)} className={ghostChip}>
                                                                <Plus className="size-3" /> Assign
                                                            </button>
                                                        )
                                                    )}

                                                    {can.update ? (
                                                        <select
                                                            value={item.status}
                                                            disabled={item.status === 'completed'}
                                                            onChange={(e) => updateTaskStatus(item.id, e.target.value)}
                                                            className={`h-7 rounded-lg border px-2 py-0.5 text-xs font-medium transition-colors focus:outline-hidden ${
                                                                item.status === 'completed'
                                                                    ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 cursor-not-allowed opacity-90'
                                                                    : item.status === 'in_progress'
                                                                        ? 'border-blue-500/40 bg-blue-500/10 text-blue-700 dark:text-blue-300'
                                                                        : item.status === 'skipped'
                                                                            ? 'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-300'
                                                                            : 'border-input bg-card text-muted-foreground hover:text-foreground'
                                                            }`}
                                                            title={item.status === 'completed' ? 'Completed tasks cannot be changed' : 'Change task status'}
                                                            aria-label={`Status for "${item.title}"`}
                                                        >
                                                            <option value="pending">Pending</option>
                                                            <option value="in_progress">In Progress</option>
                                                            <option value="completed">Completed</option>
                                                            <option value="skipped">Skipped</option>
                                                        </select>
                                                    ) : (
                                                        <span className="rounded-lg border px-2 py-0.5 text-xs font-medium capitalize text-muted-foreground">
                                                            {item.status.replace('_', ' ')}
                                                        </span>
                                                    )}

                                                    {item.due_date_formatted && (
                                                        <span className={`inline-flex items-center gap-1.5 ${item.is_overdue ? 'font-medium text-destructive' : 'text-foreground'}`}>
                                                            <Calendar className="size-3.5 text-muted-foreground" />
                                                            {item.due_date_formatted}
                                                        </span>
                                                    )}

                                                    {can.update && item.status !== 'completed' && (
                                                        <button
                                                            type="button"
                                                            onClick={() => openEditItem(item)}
                                                            className={`${iconBtn} sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100`}
                                                            title="Edit task details"
                                                            aria-label={`Edit "${item.title}"`}
                                                        >
                                                            <Pencil className="size-3.5" />
                                                        </button>
                                                    )}
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            );
                        })}
                    </div>
                )}

                {/* ============================ CAMPUSES & KYC ============================ */}
                {section === 'branches' && (
                    <div className="space-y-6">
                        <Card
                            title="KYC verification"
                            description="Track KYC status, the bank merchant account and campus confirmations."
                            action={<StatusBadge status={school.kyc_status} label={school.kyc_status.replace('_', ' ')} />}
                        >
                            {can.update && school.kyc_status !== 'verified' ? (
                                <div className="flex flex-wrap items-center gap-3">
                                    {school.kyc_status === 'not_sent' && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => router.post(`/crm/schools/${school.id}/kyc/send`, {}, { preserveScroll: true })}
                                            className="h-9 text-xs"
                                        >
                                            <Send className="size-3.5" /> Mark KYC requested
                                        </Button>
                                    )}
                                    <form onSubmit={submitVerifyKyc} className="flex flex-1 flex-wrap items-center gap-2">
                                        <Input
                                            value={kycVerifyForm.data.notes}
                                            onChange={(e) => kycVerifyForm.setData('notes', e.target.value)}
                                            placeholder="Verification notes"
                                            className="h-9 min-w-56 flex-1 text-xs"
                                        />
                                        <Button type="submit" loading={kycVerifyForm.processing} className="h-9 text-xs">
                                            <ShieldCheck className="size-3.5" /> Verify KYC
                                        </Button>
                                    </form>
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {school.kyc_status === 'verified' ? 'This school has been verified.' : 'Only users who can edit schools can change KYC status.'}
                                </p>
                            )}
                        </Card>

                        <Card
                            title={`Campuses (${school.branches.length})`}
                            description={`${school.total_student_count.toLocaleString()} students in total`}
                            action={
                                can.update && (
                                    <Button type="button" onClick={() => setShowAddBranchModal(true)} className="h-8 text-xs">
                                        <Plus className="size-3.5" /> Add campus
                                    </Button>
                                )
                            }
                            flush
                        >
                            {school.branches.length === 0 ? (
                                <EmptyNote>No campuses registered yet.</EmptyNote>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead>
                                            <tr className="border-b border-border/70 text-xs font-medium text-muted-foreground">
                                                <th className="px-5 py-3 font-medium">Campus</th>
                                                <th className="px-3 py-3 font-medium">Address</th>
                                                <th className="px-3 py-3 font-medium">Contact</th>
                                                <th className="px-3 py-3 font-medium">Grades</th>
                                                <th className="px-5 py-3 text-right font-medium">Students</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border/70">
                                            {school.branches.map((b) => (
                                                <tr key={b.id} className="transition-colors hover:bg-muted/30">
                                                    <td className="px-5 py-3 font-medium text-foreground">
                                                        {b.name}
                                                        {b.is_main && <span className="ml-2 text-xs font-normal text-primary">Main campus</span>}
                                                    </td>
                                                    <td className="px-3 py-3 text-muted-foreground">{b.address || '—'}</td>
                                                    <td className="px-3 py-3 text-muted-foreground">
                                                        {b.contact_name ? `${b.contact_name} (${b.contact_phone || '—'})` : '—'}
                                                    </td>
                                                    <td className="px-3 py-3 text-muted-foreground">
                                                        {b.grade_from || b.grade_to ? `${b.grade_from ?? '?'} – ${b.grade_to ?? '?'}` : '—'}
                                                    </td>
                                                    <td className="px-5 py-3 text-right font-medium tabular-nums text-foreground">
                                                        {b.student_count.toLocaleString()}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </Card>
                    </div>
                )}

                {/* ============================ KYC DOCUMENTS ============================ */}
                {section === 'documents' && (
                    <Card
                        title="Required KYC documents"
                        description={`${receivedDocsCount} of ${activeDocuments.length} received`}
                        flush
                    >
                        <ul className="divide-y divide-border/70">
                            {visibleDocuments.map((req) => (
                                <li key={req.category_id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                                    <div className="flex items-center gap-3">
                                        <div
                                            className={`grid size-9 place-items-center rounded-xl ${req.is_received ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'
                                                }`}
                                        >
                                            {req.is_received ? <Check className="size-4" /> : <FileText className="size-4" />}
                                        </div>
                                        <div>
                                            <div className="text-sm font-medium text-foreground">{req.name}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {req.document
                                                    ? `Uploaded by ${req.document.uploaded_by ?? 'unknown'} on ${req.document.uploaded_at?.slice(0, 10) ?? '—'}`
                                                    : uploadingCategoryId === req.category_id
                                                        ? 'Uploading...'
                                                        : 'Waiting for upload'}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-1.5">
                                        {req.document ? (
                                            <>
                                                <a
                                                    href={req.document.download_url}
                                                    className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-input bg-card px-3 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                                                >
                                                    <Download className="size-3.5" /> Download
                                                </a>
                                                {can.update && (
                                                    <button
                                                        type="button"
                                                        onClick={() => deleteRequiredDocument(req.document!.id)}
                                                        className={`${iconBtn} hover:text-destructive`}
                                                        title="Delete document"
                                                        aria-label={`Delete ${req.name}`}
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </button>
                                                )}
                                            </>
                                        ) : (
                                            can.update && (
                                                <label className="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-input bg-card px-3 text-xs font-medium text-foreground transition-colors hover:bg-muted">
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
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}

                {/* ============================ SUPPORT TICKETS ============================ */}
                {section === 'tickets' && (
                    <Card
                        title="Support tickets"
                        description={`Tickets linked to ${school.customer?.number ?? school.name}`}
                        action={
                            school.customer && (
                                <ButtonLink href={`/crm/tickets/create?customer_id=${school.customer.id}`}>
                                    <Plus className="size-4" /> New Ticket
                                </ButtonLink>
                            )
                        }
                        flush
                    >
                        {tickets.length === 0 ? (
                            <EmptyNote>No support tickets for this school yet.</EmptyNote>
                        ) : (
                            <ul className="divide-y divide-border/70 text-sm">
                                {tickets.map((t) => (
                                    <li key={t.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                                        <div className="min-w-0">
                                            <Link href={`/crm/tickets/${t.id}`} className="font-medium text-primary hover:underline">
                                                {t.ticket_number} — {t.title}
                                            </Link>
                                            <div className="mt-0.5 text-xs text-muted-foreground">
                                                {t.type ?? 'Ticket'} · Owner: {t.owner ?? '—'} · Created {t.created_at ?? '—'}
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <StatusBadge status={t.priority} label={t.priority} />
                                            <StatusBadge status={t.status} label={t.status} />
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                )}

                {/* ============================ ACTIVITIES ============================ */}
                {section === 'activities' && (
                    <Card
                        title="Activities and meetings"
                        description="Calls, training sessions, demos, and kickoff meetings"
                        action={
                            <ButtonLink
                                href={
                                    school.customer
                                        ? `/crm/activities/create?type=meeting&related_type=customer&related_id=${school.customer.id}`
                                        : `/crm/activities/create?type=meeting&related_type=organization&related_id=${school.organization?.id ?? ''}`
                                }
                            >
                                <Plus className="size-4" /> Schedule Meeting
                            </ButtonLink>
                        }
                        flush
                    >
                        {activities.length === 0 ? (
                            <EmptyNote>No activities recorded yet.</EmptyNote>
                        ) : (
                            <ul className="divide-y divide-border/70 text-sm">
                                {activities.map((a) => (
                                    <li key={a.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 hover:bg-muted/10 transition-colors">
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Link href={`/crm/activities/${a.id}`} className="font-semibold text-primary hover:underline">
                                                    {a.subject}
                                                </Link>
                                                {a.type === 'meeting' ? (
                                                    <span className="inline-flex items-center gap-1 rounded-md border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider text-blue-700">
                                                        <Calendar className="size-3" /> Meeting
                                                    </span>
                                                ) : (
                                                    <span className="rounded-md border border-border bg-muted/60 px-2 py-0.5 text-[11px] font-medium capitalize text-muted-foreground">
                                                        {a.type}
                                                    </span>
                                                )}
                                                {a.host_meeting && (
                                                    <span className="text-[11px] font-mono text-muted-foreground">
                                                        {a.host_meeting.meeting_number}
                                                    </span>
                                                )}
                                                {(a.host_meeting?.attachments_count ?? 0) > 0 && (
                                                    <span className="inline-flex items-center gap-1 rounded-md bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-700">
                                                        <Paperclip className="size-3 text-slate-500" />
                                                        {a.host_meeting?.attachments_count} file{a.host_meeting?.attachments_count === 1 ? '' : 's'}
                                                    </span>
                                                )}
                                            </div>
                                            {a.starts_at && (
                                                <p className="text-xs text-muted-foreground flex items-center gap-1.5">
                                                    <Calendar className="size-3 text-muted-foreground" />
                                                    <span>{new Date(a.starts_at).toLocaleString(undefined, { weekday: 'short', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })}</span>
                                                    {a.duration_minutes ? <span>({a.duration_minutes} mins)</span> : null}
                                                    {a.location && <span>• {a.location}</span>}
                                                </p>
                                            )}
                                            {a.body && <p className="line-clamp-2 text-xs text-muted-foreground">{a.body}</p>}
                                            {a.status === 'cancelled' && a.cancellation_reason && (
                                                <p className="text-xs text-rose-600 font-medium">
                                                    Cancelled: {a.cancellation_reason}
                                                </p>
                                            )}
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <StatusBadge status={a.status} label={a.status} />
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                )}
            </div>

            {/* ============================ MODALS ============================ */}
            {editingItem && (
                <Modal title="Task details and assignment" onClose={() => setEditingItem(null)}>
                    <form onSubmit={submitEditItem} className="space-y-4">
                        <p className="text-sm text-muted-foreground">{editingItem.title}</p>
                        <FormField label="Assigned Employee" htmlFor="edit_assignee">
                            <SearchableSelect
                                id="edit_assignee"
                                options={users.map((u) => ({ value: String(u.id), label: u.name }))}
                                value={editItemForm.data.assigned_to_user_id}
                                onChange={(val) => editItemForm.setData('assigned_to_user_id', val)}
                                placeholder="Unassigned"
                                searchPlaceholder="Search users…"
                                clearable
                            />
                        </FormField>
                        <FormField label="Due Date" htmlFor="edit_due_date" hint="Due dates cannot be edited.">
                            <Input
                                id="edit_due_date"
                                type="date"
                                value={editingItem.due_date ?? ''}
                                disabled
                                readOnly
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
                </Modal>
            )}

            {showAddChecklistModal && (
                <Modal title={`Add task to ${school.name}`} size="lg" onClose={() => setShowAddChecklistModal(false)}>
                    <form onSubmit={submitChecklistItem} className="space-y-4">
                        <FormField label="Stage Category" htmlFor="modal_chk_stage" required>
                            <Select
                                id="modal_chk_stage"
                                value={newChecklistForm.data.stage_key}
                                onChange={(e) => newChecklistForm.setData('stage_key', e.target.value)}
                            >
                                {reachedStages.map((s) => (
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
                                <SearchableSelect
                                    id="modal_chk_assignee"
                                    options={users.map((u) => ({ value: String(u.id), label: u.name }))}
                                    value={newChecklistForm.data.assigned_to_user_id}
                                    onChange={(val) => newChecklistForm.setData('assigned_to_user_id', val)}
                                    placeholder="Unassigned"
                                    searchPlaceholder="Search users…"
                                    clearable
                                />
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
                </Modal>
            )}

            {showAddBranchModal && (
                <Modal title="Add campus" size="lg" onClose={() => setShowAddBranchModal(false)}>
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
                </Modal>
            )}
        </>
    );
}

SchoolShowPage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;