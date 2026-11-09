import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ListChecks, Plus, RefreshCw, X } from 'lucide-react';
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
import AppLayout from '../../../layouts/app-layout';

type PageProps = {
    filters: {
        status: string;
    };
    stats: Stat[];
    nextPosition: number;
    can: { manage: boolean };
};

const columns: YajraColumn[] = [
    { data: 'position', title: '#', searchable: false, className: 'w-14' },
    { data: 'stage', title: 'Onboarding Stage Category' },
    { data: 'default_due_days', title: 'Default Due (+Days)', searchable: false },
    { data: 'tasks_count', title: 'Tasks in Stage', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

export default function SchoolStageCategoriesPage() {
    const { filters, stats = [], nextPosition = 13, can } = usePage<PageProps>().props;

    const [values, setValues] = useState<Record<string, string>>({
        status: filters?.status ?? '',
    });
    const [reloadKey, setReloadKey] = useState(0);
    const [showCreate, setShowCreate] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [syncing, setSyncing] = useState(false);

    const createForm = useForm({
        name: '',
        code: '',
        default_due_days: '',
        position: String(nextPosition),
    });

    const editForm = useForm({
        name: '',
        default_due_days: '',
        position: '1',
        is_active: true,
    });

    function handleAction(action: string, data: DOMStringMap) {
        if (action === 'edit' && data.id) {
            setShowCreate(false);
            setEditingId(Number(data.id));
            editForm.setData({
                name: data.name ?? '',
                default_due_days: data.defaultDueDays ?? '',
                position: data.position ?? '1',
                is_active: data.isActive === '1',
            });
        }
    }

    function submitCreate(e: FormEvent) {
        e.preventDefault();
        createForm.post('/crm/schools/checklist-templates/stages', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset('name', 'code', 'default_due_days');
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
        editForm.patch(`/crm/schools/checklist-templates/stages/${editingId}`, {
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
                aria-label="Filter by Status"
                value={values.status}
                onChange={(e) => setValues({ status: e.target.value })}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Status: All Stages</option>
                <option value="active">Status: Active Only</option>
                <option value="inactive">Status: Inactive Only</option>
            </select>

            {values.status && (
                <button
                    type="button"
                    onClick={() => setValues({ status: '' })}
                    className="h-10 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                >
                    Clear filters
                </button>
            )}
        </div>
    );

    return (
        <>
            <Head title="Stage Categories · Schools · CRM" />
            <PageHeader
                variant="hero"
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/leads' },
                    { label: 'Schools', href: '/crm/schools' },
                    { label: 'Stage Categories' },
                ]}
                title="Onboarding Stage Categories"
                description="Manage school onboarding stage categories (Lead, KYC & Verification, Kickoff Meeting, School Setup, etc.), default due-day offsets, and active/inactive status."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <ButtonLink href="/crm/schools/stage-tasks" variant="outline">
                            <ListChecks className="size-4" />
                            Stage Tasks DataTable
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
                                    {showCreate ? 'Close Form' : 'New Stage Category'}
                                </Button>
                            </>
                        )}
                    </div>
                }
            />

            <ModuleSubnav module="schools" className="flex lg:flex" />
            <FlashMessage />
            <StatCards stats={stats} />

            {can.manage && showCreate && (
                <section className="mb-6 overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                    <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                        <div>
                            <h2 className="text-sm font-bold text-foreground">Create New Onboarding Stage Category</h2>
                            <p className="text-xs text-muted-foreground">
                                Add a new onboarding stage category that can hold checklist tasks.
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
                    <form onSubmit={submitCreate} className="grid gap-4 p-5 md:grid-cols-5">
                        <div className="md:col-span-2">
                            <FormField label="Stage Category Name" htmlFor="st_create_name" error={createForm.errors.name} required>
                                <Input
                                    id="st_create_name"
                                    value={createForm.data.name}
                                    onChange={(e) => createForm.setData('name', e.target.value)}
                                    placeholder="e.g. Hardware & POS Deployment"
                                />
                            </FormField>
                        </div>
                        <div>
                            <FormField label="Stage Code (Optional)" htmlFor="st_create_code" error={createForm.errors.code}>
                                <Input
                                    id="st_create_code"
                                    value={createForm.data.code}
                                    onChange={(e) => createForm.setData('code', e.target.value)}
                                    placeholder="Auto-generated"
                                />
                            </FormField>
                        </div>
                        <div>
                            <FormField label="Default Due (+Days)" htmlFor="st_create_due">
                                <Input
                                    id="st_create_due"
                                    type="number"
                                    min={0}
                                    value={createForm.data.default_due_days}
                                    onChange={(e) => createForm.setData('default_due_days', e.target.value)}
                                    placeholder="e.g. 14"
                                />
                            </FormField>
                        </div>
                        <div className="flex items-end gap-2">
                            <div className="w-20">
                                <FormField label="Order" htmlFor="st_create_pos">
                                    <Input
                                        id="st_create_pos"
                                        type="number"
                                        min={1}
                                        value={createForm.data.position}
                                        onChange={(e) => createForm.setData('position', e.target.value)}
                                    />
                                </FormField>
                            </div>
                            <Button type="submit" loading={createForm.processing} className="flex-1">
                                <Plus className="size-4" /> Save Stage
                            </Button>
                        </div>
                    </form>
                </section>
            )}

            {can.manage && editingId !== null && (
                <section className="mb-6 overflow-hidden rounded-2xl border border-[#BED6F7] bg-card shadow-2xs">
                    <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                        <h2 className="text-sm font-bold text-primary">Edit Stage Category</h2>
                        <button
                            type="button"
                            onClick={() => setEditingId(null)}
                            className="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            <X className="size-4" />
                        </button>
                    </header>
                    <form onSubmit={submitEdit} className="grid gap-4 p-5 md:grid-cols-5">
                        <div className="md:col-span-2">
                            <FormField label="Stage Category Name" htmlFor="st_edit_name" error={editForm.errors.name} required>
                                <Input
                                    id="st_edit_name"
                                    value={editForm.data.name}
                                    onChange={(e) => editForm.setData('name', e.target.value)}
                                />
                            </FormField>
                        </div>
                        <div>
                            <FormField label="Default Due (+Days)" htmlFor="st_edit_due">
                                <Input
                                    id="st_edit_due"
                                    type="number"
                                    min={0}
                                    value={editForm.data.default_due_days}
                                    onChange={(e) => editForm.setData('default_due_days', e.target.value)}
                                />
                            </FormField>
                        </div>
                        <div>
                            <FormField label="Stage Order" htmlFor="st_edit_pos">
                                <Input
                                    id="st_edit_pos"
                                    type="number"
                                    min={1}
                                    value={editForm.data.position}
                                    onChange={(e) => editForm.setData('position', e.target.value)}
                                />
                            </FormField>
                        </div>
                        <div className="flex items-end gap-2">
                            <Button type="submit" loading={editForm.processing} className="flex-1">
                                Update Stage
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
                ajaxUrl="/crm/schools/stage-categories/data"
                columns={columns}
                order={[0, 'asc']}
                params={values}
                reloadKey={reloadKey}
                toolbar={toolbar}
                onAction={handleAction}
                searchPlaceholder="Search stage category by name or code..."
                emptyMessage="No stage categories found."
            />
        </>
    );
}

SchoolStageCategoriesPage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
