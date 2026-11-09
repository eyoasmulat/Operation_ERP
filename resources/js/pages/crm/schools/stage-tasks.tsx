import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Layers, Plus, RefreshCw, X } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import StatCards, { type Stat } from '../../../components/crm/stat-cards';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import AppLayout from '../../../layouts/app-layout';

type StageOption = {
    id: number;
    code: string;
    name: string;
    position: number;
    is_active: boolean;
};

type PageProps = {
    filters: {
        stage_id: string;
        group_name: string;
        status: string;
    };
    stats: Stat[];
    stages: StageOption[];
    groups: string[];
    can: { manage: boolean };
};

const columns: YajraColumn[] = [
    { data: 'position', title: '#', searchable: false, className: 'w-16' },
    { data: 'title', title: 'Checklist Task Title' },
    { data: 'stage', title: 'Onboarding Stage Category', searchable: false },
    { data: 'group_name', title: 'Sub-Group', searchable: false, orderable: false },
    { data: 'timings', title: 'Default Due & Reminder', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

export default function SchoolStageTasksPage() {
    const { filters, stats = [], stages = [], groups = [], can } = usePage<PageProps>().props;

    const [values, setValues] = useState<Record<string, string>>({
        stage_id: filters?.stage_id ?? '',
        group_name: filters?.group_name ?? '',
        status: filters?.status ?? '',
    });
    const [reloadKey, setReloadKey] = useState(0);
    const [showCreate, setShowCreate] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [syncing, setSyncing] = useState(false);

    const createForm = useForm({
        stage_id: filters?.stage_id || (stages[0]?.id ? String(stages[0].id) : ''),
        group_name: 'General',
        title: '',
        default_due_days: '7',
        default_remind_days: '1',
    });

    const editForm = useForm({
        stage_id: '',
        group_name: '',
        title: '',
        default_due_days: '',
        default_remind_days: '1',
        position: '1',
        is_active: true,
    });

    const hasActiveFilters = Boolean(values.stage_id || values.group_name || values.status);

    function handleFilterChange(name: string, value: string) {
        setValues((current) => ({ ...current, [name]: value }));
        if (name === 'stage_id' && value) {
            createForm.setData('stage_id', value);
        }
    }

    function handleClearFilters() {
        setValues({
            stage_id: '',
            group_name: '',
            status: '',
        });

        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        if (searchInput && searchInput.value) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function handleAction(action: string, data: DOMStringMap) {
        if (action === 'edit' && data.id) {
            setShowCreate(false);
            setEditingId(Number(data.id));
            editForm.setData({
                stage_id: data.stageId ?? '',
                group_name: data.groupName ?? '',
                title: data.title ?? '',
                default_due_days: data.defaultDueDays ?? '',
                default_remind_days: data.defaultRemindDays ?? '1',
                position: data.position ?? '1',
                is_active: data.isActive === '1',
            });
            return;
        }

        if (action === 'delete' && data.id) {
            router.delete(`/crm/schools/checklist-templates/items/${data.id}`, {
                preserveScroll: true,
                onSuccess: () => setReloadKey((k) => k + 1),
            });
        }
    }

    function submitCreate(e: FormEvent) {
        e.preventDefault();
        createForm.post('/crm/schools/checklist-templates/items', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset('title');
                setShowCreate(false);
                setReloadKey((k) => k + 1);
            },
        });
    }

    function submitEdit(e: FormEvent) {
        e.preventDefault();
        if (!editingId) {
            return;
        }
        editForm.patch(`/crm/schools/checklist-templates/items/${editingId}`, {
            preserveScroll: true,
            onSuccess: () => {
                setEditingId(null);
                setReloadKey((k) => k + 1);
            },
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

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <select
                aria-label="Filter by Stage Category"
                value={values.stage_id}
                onChange={(e) => handleFilterChange('stage_id', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Stage Category: All ({stages.length} Stages)</option>
                {stages.map((s) => (
                    <option key={s.id} value={String(s.id)}>
                        Stage {s.position}: {s.name} {!s.is_active ? '(Inactive)' : ''}
                    </option>
                ))}
            </select>

            <select
                aria-label="Filter by Sub-Group"
                value={values.group_name}
                onChange={(e) => handleFilterChange('group_name', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Sub-Group: All</option>
                <option value="__none__">No Sub-Group</option>
                {groups.map((g) => (
                    <option key={g} value={g}>
                        Sub-Group: {g}
                    </option>
                ))}
            </select>

            <select
                aria-label="Filter by Status"
                value={values.status}
                onChange={(e) => handleFilterChange('status', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Status: All Tasks</option>
                <option value="active">Status: Active Only</option>
                <option value="inactive">Status: Inactive Only</option>
            </select>

            {hasActiveFilters && (
                <button
                    type="button"
                    onClick={handleClearFilters}
                    className="h-10 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                >
                    Clear filters
                </button>
            )}
        </div>
    );

    return (
        <>
            <Head title="Stage Tasks · Schools · CRM" />
            <PageHeader
                variant="hero"
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/leads' },
                    { label: 'Schools', href: '/crm/schools' },
                    { label: 'Stage Tasks' },
                ]}
                title="Onboarding Stage Tasks"
                description="All onboarding checklist tasks across stages, filterable by Stage Category, Sub-Group, and Active/Inactive status."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <ButtonLink href="/crm/schools/stage-categories" variant="outline">
                            <Layers className="size-4" />
                            Stage Categories
                        </ButtonLink>
                        {can.manage && (
                            <>
                                <Button type="button" variant="outline" onClick={syncAllSchools} loading={syncing}>
                                    <RefreshCw className="size-4" />
                                    Sync to Schools
                                </Button>
                                <Button
                                    type="button"
                                    onClick={() => {
                                        setEditingId(null);
                                        setShowCreate((v) => !v);
                                    }}
                                >
                                    <Plus className="size-4" />
                                    {showCreate ? 'Close Form' : 'New Stage Task'}
                                </Button>
                            </>
                        )}
                    </div>
                }
            />

            <ModuleSubnav module="schools" className="flex lg:flex" />
            <FlashMessage />
            <StatCards stats={stats} />

            {/* Quick Stage Category Filter Bar */}
            <div className="mb-5 flex flex-wrap items-center gap-1.5 rounded-2xl border border-border bg-card p-2.5 shadow-2xs">
                <button
                    type="button"
                    onClick={() => handleFilterChange('stage_id', '')}
                    className={`rounded-lg px-3 py-1.5 text-xs font-bold transition-colors ${
                        values.stage_id === ''
                            ? 'border border-[#BED6F7] bg-(--ait-card-header-well) text-primary'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    }`}
                >
                    All Stages
                </button>
                {stages.map((stage) => {
                    const active = values.stage_id === String(stage.id);
                    return (
                        <button
                            key={stage.id}
                            type="button"
                            onClick={() => handleFilterChange('stage_id', active ? '' : String(stage.id))}
                            className={`rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors ${
                                active
                                    ? 'border border-[#BED6F7] bg-(--ait-card-header-well) font-bold text-primary'
                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                            }`}
                        >
                            {stage.position}. {stage.name}
                        </button>
                    );
                })}
            </div>

            {can.manage && showCreate && (
                <section className="mb-6 overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                    <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                        <div>
                            <h2 className="text-sm font-bold text-foreground">Create New Stage Task</h2>
                            <p className="text-xs text-muted-foreground">
                                Add a checklist task under an onboarding stage category.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setShowCreate(false)}
                            className="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            <X className="size-4" />
                        </button>
                    </header>
                    <form onSubmit={submitCreate} className="grid gap-4 p-5 md:grid-cols-6">
                        <div className="md:col-span-2">
                            <FormField label="Stage Category" htmlFor="tk_create_stage" error={createForm.errors.stage_id} required>
                                <Select
                                    id="tk_create_stage"
                                    value={createForm.data.stage_id}
                                    onChange={(e) => createForm.setData('stage_id', e.target.value)}
                                >
                                    {stages.map((st) => (
                                        <option key={st.id} value={st.id}>
                                            {st.position}. {st.name}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                        </div>
                        <div>
                            <FormField label="Sub-Group (Optional)" htmlFor="tk_create_group">
                                <Input
                                    id="tk_create_group"
                                    value={createForm.data.group_name}
                                    onChange={(e) => createForm.setData('group_name', e.target.value)}
                                    placeholder="General"
                                />
                            </FormField>
                        </div>
                        <div className="md:col-span-2">
                            <FormField label="Task Title" htmlFor="tk_create_title" error={createForm.errors.title} required>
                                <Input
                                    id="tk_create_title"
                                    value={createForm.data.title}
                                    onChange={(e) => createForm.setData('title', e.target.value)}
                                    placeholder="e.g. Configure grade-level tuition fee rules"
                                />
                            </FormField>
                        </div>
                        <div className="flex items-end gap-2">
                            <div className="w-20">
                                <FormField label="Due (+d)" htmlFor="tk_create_due">
                                    <Input
                                        id="tk_create_due"
                                        type="number"
                                        min={0}
                                        value={createForm.data.default_due_days}
                                        onChange={(e) => createForm.setData('default_due_days', e.target.value)}
                                    />
                                </FormField>
                            </div>
                            <Button type="submit" loading={createForm.processing} className="flex-1">
                                <Plus className="size-4" /> Save
                            </Button>
                        </div>
                    </form>
                </section>
            )}

            {can.manage && editingId !== null && (
                <section className="mb-6 overflow-hidden rounded-2xl border border-[#BED6F7] bg-card shadow-2xs">
                    <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                        <h2 className="text-sm font-bold text-primary">Edit Stage Task</h2>
                        <button
                            type="button"
                            onClick={() => setEditingId(null)}
                            className="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            <X className="size-4" />
                        </button>
                    </header>
                    <form onSubmit={submitEdit} className="grid gap-4 p-5 md:grid-cols-6">
                        <div>
                            <FormField label="Stage Category" htmlFor="tk_edit_stage" required>
                                <Select
                                    id="tk_edit_stage"
                                    value={editForm.data.stage_id}
                                    onChange={(e) => editForm.setData('stage_id', e.target.value)}
                                >
                                    {stages.map((st) => (
                                        <option key={st.id} value={st.id}>
                                            {st.position}. {st.name}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                        </div>
                        <div>
                            <FormField label="Sub-Group" htmlFor="tk_edit_group">
                                <Input
                                    id="tk_edit_group"
                                    value={editForm.data.group_name}
                                    onChange={(e) => editForm.setData('group_name', e.target.value)}
                                    placeholder="None"
                                />
                            </FormField>
                        </div>
                        <div className="md:col-span-2">
                            <FormField label="Task Title" htmlFor="tk_edit_title" error={editForm.errors.title} required>
                                <Input
                                    id="tk_edit_title"
                                    value={editForm.data.title}
                                    onChange={(e) => editForm.setData('title', e.target.value)}
                                />
                            </FormField>
                        </div>
                        <div>
                            <FormField label="Default Due (+Days)" htmlFor="tk_edit_due">
                                <Input
                                    id="tk_edit_due"
                                    type="number"
                                    min={0}
                                    value={editForm.data.default_due_days}
                                    onChange={(e) => editForm.setData('default_due_days', e.target.value)}
                                />
                            </FormField>
                        </div>
                        <div className="flex items-end gap-2">
                            <Button type="submit" loading={editForm.processing} className="flex-1">
                                Update Task
                            </Button>
                            <Button type="button" variant="outline" onClick={() => setEditingId(null)}>
                                Cancel
                            </Button>
                        </div>
                    </form>
                </section>
            )}

            <YajraTable
                variant="table"
                ajaxUrl="/crm/schools/stage-tasks/data"
                columns={columns}
                order={[0, 'asc']}
                params={values}
                reloadKey={reloadKey}
                toolbar={toolbar}
                onAction={handleAction}
                searchPlaceholder="Search stage tasks by title, sub-group, or stage category..."
                emptyMessage="No stage tasks match the selected filters."
            />
        </>
    );
}

SchoolStageTasksPage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
