import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    FileText,
    Layers,
    Plus,
    RefreshCw,
    Trash2,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import AppLayout from '../../../layouts/app-layout';

type TemplateItemRow = {
    id: number;
    stage_id: number;
    group_name: string | null;
    title: string;
    description: string | null;
    position: number;
    default_due_days: number | null;
    default_remind_days: number;
    is_active: boolean;
};

type StageRow = {
    id: number;
    key: string;
    label: string;
    position: number;
    is_active: boolean;
    templates: TemplateItemRow[];
};

type DocumentCategoryRow = {
    id: number;
    code: string;
    name: string;
    position: number;
    is_active: boolean;
};

type Props = {
    stages: StageRow[];
    documentCategories: DocumentCategoryRow[];
    can: { manage: boolean };
};

export default function SchoolChecklistTemplatesPage() {
    const { stages = [], documentCategories = [], can } = usePage<Props>().props;

    const [activeTab, setActiveTab] = useState<'stages' | 'documents'>('stages');
    const [collapsedStages, setCollapsedStages] = useState<Record<number, boolean>>({});
    const [syncing, setSyncing] = useState(false);

    const newStageForm = useForm({
        label: '',
        key: '',
        position: String(stages.length + 1),
    });

    const newTemplateForm = useForm({
        stage_id: stages[0]?.id ? String(stages[0].id) : '',
        group_name: 'General',
        title: '',
        default_due_days: '7',
        default_remind_days: '1',
    });

    const newDocForm = useForm({
        name: '',
        code: '',
    });

    function toggleCollapse(stageId: number) {
        setCollapsedStages((prev) => ({ ...prev, [stageId]: !prev[stageId] }));
    }

    function submitNewStage(e: FormEvent) {
        e.preventDefault();
        newStageForm.post('/crm/schools/checklist-templates/stages', {
            preserveScroll: true,
            onSuccess: () => newStageForm.reset('label', 'key'),
        });
    }

    function submitNewTemplate(e: FormEvent) {
        e.preventDefault();
        newTemplateForm.post('/crm/schools/checklist-templates/items', {
            preserveScroll: true,
            onSuccess: () => newTemplateForm.reset('title'),
        });
    }

    function submitNewDocument(e: FormEvent) {
        e.preventDefault();
        newDocForm.post('/crm/schools/document-requirements', {
            preserveScroll: true,
            onSuccess: () => newDocForm.reset(),
        });
    }

    function syncAllSchools() {
        setSyncing(true);
        router.post(
            '/crm/schools/checklist-templates/sync',
            {},
            {
                preserveScroll: true,
                onFinish: () => setSyncing(false),
            },
        );
    }

    const totalActiveStages = stages.filter((s) => s.is_active).length;
    const totalActiveItems = stages
        .filter((s) => s.is_active)
        .reduce((sum, s) => sum + s.templates.filter((t) => t.is_active).length, 0);
    const totalActiveDocs = documentCategories.filter((d) => d.is_active).length;

    return (
        <>
            <Head title="Checklist & Document Templates · Schools · CRM" />
            <PageHeader
                variant="hero"
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/leads' },
                    { label: 'Schools', href: '/crm/schools' },
                    { label: 'Checklist & Document Templates' },
                ]}
                title="School Onboarding Stages, Checklist & Document Templates"
                description={`Configure the ${totalActiveStages} active stages, ${totalActiveItems} active checklist tasks, and ${totalActiveDocs} required KYC documents for school onboarding.`}
                actions={
                    can.manage ? (
                        <Button type="button" onClick={syncAllSchools} loading={syncing}>
                            <RefreshCw className="size-4" />
                            Sync Templates to Existing Schools
                        </Button>
                    ) : undefined
                }
            />

            <ModuleSubnav module="schools" className="flex lg:flex" />
            <FlashMessage />

            {/* Switcher Tabs */}
            <div className="mb-6 flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    onClick={() => setActiveTab('stages')}
                    className={`inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold transition-all ${
                        activeTab === 'stages'
                            ? 'border-[#BED6F7] bg-(--ait-card-header-well) text-primary shadow-2xs'
                            : 'border-border bg-card text-muted-foreground hover:text-foreground'
                    }`}
                >
                    <Layers className="size-4" />
                    Onboarding Stages & Checklist Items ({totalActiveStages} Stages · {totalActiveItems} Active Tasks)
                </button>
                <button
                    type="button"
                    onClick={() => setActiveTab('documents')}
                    className={`inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold transition-all ${
                        activeTab === 'documents'
                            ? 'border-[#BED6F7] bg-(--ait-card-header-well) text-primary shadow-2xs'
                            : 'border-border bg-card text-muted-foreground hover:text-foreground'
                    }`}
                >
                    <FileText className="size-4" />
                    Required KYC & Onboarding Documents ({totalActiveDocs} Active / {documentCategories.length} Total)
                </button>
            </div>

            {activeTab === 'stages' && (
                <div className="space-y-6">
                    {can.manage && (
                        <div className="grid gap-6 lg:grid-cols-2">
                            {/* Add New Stage (Category) */}
                            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                                <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                    <h2 className="text-sm font-bold text-foreground">1. Add New Onboarding Stage (Category)</h2>
                                    <p className="text-xs text-muted-foreground">
                                        Create a new implementation stage header (e.g. Data Migration, Post-Go-Live Audit).
                                    </p>
                                </header>
                                <form onSubmit={submitNewStage} className="grid gap-4 p-5 sm:grid-cols-3">
                                    <div className="sm:col-span-2">
                                        <FormField label="Stage Title" htmlFor="st_label" error={newStageForm.errors.label} required>
                                            <Input
                                                id="st_label"
                                                value={newStageForm.data.label}
                                                onChange={(e) => newStageForm.setData('label', e.target.value)}
                                                placeholder="e.g. Hardware & POS Deployment"
                                            />
                                        </FormField>
                                    </div>
                                    <div>
                                        <FormField label="Order" htmlFor="st_pos">
                                            <Input
                                                id="st_pos"
                                                type="number"
                                                min={1}
                                                value={newStageForm.data.position}
                                                onChange={(e) => newStageForm.setData('position', e.target.value)}
                                            />
                                        </FormField>
                                    </div>
                                    <div className="sm:col-span-3 flex justify-end">
                                        <Button type="submit" loading={newStageForm.processing}>
                                            <Plus className="size-4" /> Create Stage
                                        </Button>
                                    </div>
                                </form>
                            </section>

                            {/* Add New Checklist Item Template */}
                            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                                <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                                    <h2 className="text-sm font-bold text-foreground">2. Add Checklist Task Under a Stage</h2>
                                    <p className="text-xs text-muted-foreground">
                                        Add a checklist task template with default due-day offset and reminder days.
                                    </p>
                                </header>
                                <form onSubmit={submitNewTemplate} className="grid gap-4 p-5 sm:grid-cols-6">
                                    <div className="sm:col-span-3">
                                        <FormField label="Stage (Category)" htmlFor="tpl_stage" required>
                                            <Select
                                                id="tpl_stage"
                                                value={newTemplateForm.data.stage_id}
                                                onChange={(e) => newTemplateForm.setData('stage_id', e.target.value)}
                                            >
                                                {stages.map((st) => (
                                                    <option key={st.id} value={st.id}>
                                                        {st.position}. {st.label} {!st.is_active ? '(Inactive)' : ''}
                                                    </option>
                                                ))}
                                            </Select>
                                        </FormField>
                                    </div>
                                    <div className="sm:col-span-3">
                                        <FormField label="Sub-Group Header (Optional)" htmlFor="tpl_group">
                                            <Input
                                                id="tpl_group"
                                                value={newTemplateForm.data.group_name}
                                                onChange={(e) => newTemplateForm.setData('group_name', e.target.value)}
                                                placeholder="General (leave blank for none)"
                                            />
                                        </FormField>
                                    </div>
                                    <div className="sm:col-span-4">
                                        <FormField label="Checklist Item Title" htmlFor="tpl_title" error={newTemplateForm.errors.title} required>
                                            <Input
                                                id="tpl_title"
                                                value={newTemplateForm.data.title}
                                                onChange={(e) => newTemplateForm.setData('title', e.target.value)}
                                                placeholder="e.g. Configure grade-level tuition fee rules"
                                            />
                                        </FormField>
                                    </div>
                                    <div>
                                        <FormField label="Due (+Days)" htmlFor="tpl_due">
                                            <Input
                                                id="tpl_due"
                                                type="number"
                                                min={0}
                                                value={newTemplateForm.data.default_due_days}
                                                onChange={(e) => newTemplateForm.setData('default_due_days', e.target.value)}
                                            />
                                        </FormField>
                                    </div>
                                    <div>
                                        <FormField label="Remind" htmlFor="tpl_rem">
                                            <Input
                                                id="tpl_rem"
                                                type="number"
                                                min={0}
                                                value={newTemplateForm.data.default_remind_days}
                                                onChange={(e) => newTemplateForm.setData('default_remind_days', e.target.value)}
                                            />
                                        </FormField>
                                    </div>
                                    <div className="sm:col-span-6 flex justify-end">
                                        <Button type="submit" loading={newTemplateForm.processing}>
                                            <Plus className="size-4" /> Add Checklist Item
                                        </Button>
                                    </div>
                                </form>
                            </section>
                        </div>
                    )}

                    {/* All Stages & Their Checklist Items */}
                    <div className="space-y-4">
                        {stages.map((stage) => {
                            const isCollapsed = Boolean(collapsedStages[stage.id]);
                            return (
                                <section
                                    key={stage.id}
                                    className={`overflow-hidden rounded-2xl border border-border bg-card shadow-2xs ${
                                        !stage.is_active ? 'opacity-65' : ''
                                    }`}
                                >
                                    <header className="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                                        <div className="flex items-center gap-3">
                                            <button
                                                type="button"
                                                onClick={() => toggleCollapse(stage.id)}
                                                className="inline-flex items-center gap-2 text-left"
                                            >
                                                {isCollapsed ? <ChevronRight className="size-4" /> : <ChevronDown className="size-4" />}
                                                <span className="inline-flex size-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-white">
                                                    {stage.position}
                                                </span>
                                            </button>
                                            <input
                                                type="text"
                                                defaultValue={stage.label}
                                                disabled={!can.manage}
                                                aria-label={`Stage title ${stage.label}`}
                                                onBlur={(e) => {
                                                    const nextLabel = e.target.value.trim();
                                                    if (nextLabel && nextLabel !== stage.label) {
                                                        router.patch(
                                                            `/crm/schools/checklist-templates/stages/${stage.id}`,
                                                            { label: nextLabel },
                                                            { preserveScroll: true },
                                                        );
                                                    }
                                                }}
                                                className="rounded-lg border border-transparent bg-transparent px-2 py-1 text-sm font-bold text-foreground hover:border-border focus:border-primary focus:bg-card focus:outline-none"
                                            />
                                            <span className="font-mono text-xs text-muted-foreground">({stage.key})</span>
                                            {!stage.is_active && (
                                                <span className="rounded bg-muted px-2 py-0.5 text-[10px] font-bold uppercase text-muted-foreground">
                                                    Stage Inactive
                                                </span>
                                            )}
                                        </div>

                                        <div className="flex items-center gap-2.5">
                                            <span className="font-mono text-xs font-semibold text-muted-foreground">
                                                {stage.templates.filter((t) => t.is_active).length}/{stage.templates.length} active items
                                            </span>
                                            {can.manage && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.patch(
                                                            `/crm/schools/checklist-templates/stages/${stage.id}`,
                                                            { is_active: !stage.is_active },
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                    className={`rounded-lg border px-2.5 py-1 text-xs font-semibold ${
                                                        stage.is_active
                                                            ? 'border-border bg-card text-muted-foreground hover:text-foreground'
                                                            : 'border-emerald-300 bg-emerald-50 text-emerald-700'
                                                    }`}
                                                >
                                                    {stage.is_active ? 'Deactivate Stage' : 'Activate Stage'}
                                                </button>
                                            )}
                                        </div>
                                    </header>

                                    {!isCollapsed && (
                                        <div className="divide-y divide-border">
                                            {stage.templates.map((tpl) => (
                                                <div
                                                    key={tpl.id}
                                                    className={`flex flex-wrap items-center justify-between gap-3 px-5 py-3 ${
                                                        !tpl.is_active ? 'bg-muted/30 opacity-60' : ''
                                                    }`}
                                                >
                                                    <div className="flex min-w-64 flex-1 flex-wrap items-center gap-2.5">
                                                        <span className="w-6 text-center font-mono text-xs font-semibold text-muted-foreground">
                                                            {tpl.position}.
                                                        </span>
                                                        <input
                                                            type="text"
                                                            defaultValue={tpl.title}
                                                            disabled={!can.manage}
                                                            aria-label={`Checklist template title ${tpl.title}`}
                                                            onBlur={(e) => {
                                                                const nextTitle = e.target.value.trim();
                                                                if (nextTitle && nextTitle !== tpl.title) {
                                                                    router.patch(
                                                                        `/crm/schools/checklist-templates/items/${tpl.id}`,
                                                                        { title: nextTitle },
                                                                        { preserveScroll: true },
                                                                    );
                                                                }
                                                            }}
                                                            className="min-w-64 flex-1 rounded-lg border border-transparent bg-transparent px-2 py-1 text-sm font-semibold text-foreground hover:border-border focus:border-primary focus:bg-card focus:outline-none"
                                                        />
                                                    </div>

                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <div className="flex items-center gap-1 rounded-lg border border-input bg-card px-2">
                                                            <span className="text-[11px] text-muted-foreground">Group:</span>
                                                            <input
                                                                type="text"
                                                                defaultValue={tpl.group_name ?? ''}
                                                                placeholder="None"
                                                                disabled={!can.manage}
                                                                aria-label={`Sub-group for ${tpl.title}`}
                                                                onBlur={(e) => {
                                                                    const nextGroup = e.target.value.trim() || null;
                                                                    if (nextGroup !== tpl.group_name) {
                                                                        router.patch(
                                                                            `/crm/schools/checklist-templates/items/${tpl.id}`,
                                                                            { group_name: nextGroup },
                                                                            { preserveScroll: true },
                                                                        );
                                                                    }
                                                                }}
                                                                className="h-7 w-20 bg-transparent text-xs font-semibold text-primary focus:outline-none"
                                                            />
                                                        </div>

                                                        <div className="flex items-center gap-1 rounded-lg border border-input bg-card px-2">
                                                            <span className="text-[11px] text-muted-foreground">Due +Days:</span>
                                                            <input
                                                                type="number"
                                                                min={0}
                                                                max={365}
                                                                defaultValue={tpl.default_due_days ?? 0}
                                                                disabled={!can.manage}
                                                                aria-label={`Default due days for ${tpl.title}`}
                                                                onBlur={(e) => {
                                                                    const nextDue = Number(e.target.value || 0);
                                                                    if (nextDue !== (tpl.default_due_days ?? 0)) {
                                                                        router.patch(
                                                                            `/crm/schools/checklist-templates/items/${tpl.id}`,
                                                                            { default_due_days: nextDue },
                                                                            { preserveScroll: true },
                                                                        );
                                                                    }
                                                                }}
                                                                className="h-7 w-12 bg-transparent text-center text-xs font-medium text-foreground focus:outline-none"
                                                            />
                                                        </div>

                                                        <div className="flex items-center gap-1 rounded-lg border border-input bg-card px-2">
                                                            <span className="text-[11px] text-muted-foreground">Remind:</span>
                                                            <input
                                                                type="number"
                                                                min={0}
                                                                max={60}
                                                                defaultValue={tpl.default_remind_days}
                                                                disabled={!can.manage}
                                                                aria-label={`Default remind days for ${tpl.title}`}
                                                                onBlur={(e) => {
                                                                    const nextRem = Number(e.target.value || 1);
                                                                    if (nextRem !== tpl.default_remind_days) {
                                                                        router.patch(
                                                                            `/crm/schools/checklist-templates/items/${tpl.id}`,
                                                                            { default_remind_days: nextRem },
                                                                            { preserveScroll: true },
                                                                        );
                                                                    }
                                                                }}
                                                                className="h-7 w-10 bg-transparent text-center text-xs font-medium text-foreground focus:outline-none"
                                                            />
                                                        </div>

                                                        {can.manage && (
                                                            <>
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        router.patch(
                                                                            `/crm/schools/checklist-templates/items/${tpl.id}`,
                                                                            { is_active: !tpl.is_active },
                                                                            { preserveScroll: true },
                                                                        )
                                                                    }
                                                                    className={`rounded-lg border px-2.5 py-1 text-xs font-semibold ${
                                                                        tpl.is_active
                                                                            ? 'border-border bg-background text-muted-foreground hover:text-foreground'
                                                                            : 'border-emerald-300 bg-emerald-50 text-emerald-700'
                                                                    }`}
                                                                >
                                                                    {tpl.is_active ? 'Make Inactive' : 'Make Active'}
                                                                </button>

                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        router.delete(
                                                                            `/crm/schools/checklist-templates/items/${tpl.id}`,
                                                                            { preserveScroll: true },
                                                                        )
                                                                    }
                                                                    className="rounded-lg border border-border p-1.5 text-destructive hover:bg-red-50"
                                                                    title="Delete checklist template"
                                                                >
                                                                    <Trash2 className="size-3.5" />
                                                                </button>
                                                            </>
                                                        )}
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </section>
                            );
                        })}
                    </div>
                </div>
            )}

            {activeTab === 'documents' && (
                <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                    <header className="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                        <div>
                            <h2 className="text-sm font-bold text-foreground">
                                Required School KYC & Merchant Onboarding Documents ({totalActiveDocs} Active)
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Add new document requirements or deactivate document types that are no longer required.
                            </p>
                        </div>
                    </header>

                    {can.manage && (
                        <form
                            onSubmit={submitNewDocument}
                            className="flex flex-wrap items-end gap-3 border-b border-border bg-muted/20 px-5 py-3.5"
                        >
                            <div className="min-w-64 flex-1">
                                <FormField label="New Required Document Name" htmlFor="doc_name" error={newDocForm.errors.name} required>
                                    <Input
                                        id="doc_name"
                                        value={newDocForm.data.name}
                                        onChange={(e) => newDocForm.setData('name', e.target.value)}
                                        placeholder="e.g. Board resolution for fee collection account"
                                    />
                                </FormField>
                            </div>
                            <Button type="submit" loading={newDocForm.processing}>
                                <Plus className="size-4" /> Add Required Document
                            </Button>
                        </form>
                    )}

                    <div className="divide-y divide-border">
                        {documentCategories.map((doc, idx) => (
                            <div
                                key={doc.id}
                                className={`flex flex-wrap items-center justify-between gap-4 px-5 py-3.5 ${
                                    !doc.is_active ? 'bg-muted/30 opacity-65' : ''
                                }`}
                            >
                                <div className="flex items-center gap-3">
                                    <span className="flex size-6 items-center justify-center rounded-full bg-muted text-xs font-bold text-muted-foreground">
                                        {idx + 1}
                                    </span>
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <span
                                                className={`text-sm font-semibold ${
                                                    doc.is_active ? 'text-foreground' : 'text-muted-foreground line-through'
                                                }`}
                                            >
                                                {doc.name}
                                            </span>
                                            {doc.is_active ? (
                                                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700">
                                                    <CheckCircle2 className="size-3" /> Active
                                                </span>
                                            ) : (
                                                <span className="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-muted-foreground">
                                                    Inactive
                                                </span>
                                            )}
                                        </div>
                                        <div className="font-mono text-xs text-muted-foreground">Code: {doc.code}</div>
                                    </div>
                                </div>

                                {can.manage && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.post(
                                                `/crm/schools/document-requirements/${doc.id}/toggle`,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                        className={`rounded-lg border px-3 py-1.5 text-xs font-semibold ${
                                            doc.is_active
                                                ? 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground'
                                                : 'border-emerald-300 bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                        }`}
                                    >
                                        {doc.is_active ? 'Make Inactive' : 'Make Active'}
                                    </button>
                                )}
                            </div>
                        ))}
                    </div>
                </section>
            )}
        </>
    );
}

SchoolChecklistTemplatesPage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
