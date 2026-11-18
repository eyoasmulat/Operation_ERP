
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useCallback, useState } from 'react';
import { Badge } from '../../components/access/ui';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { FormRow, SelectBox } from '../../components/performance/form-controls';
import FormDialog from '../../components/performance/form-dialog';
import PerformancePage from '../../components/performance/performance-page';
import { Button } from '../../components/shadcn/button';
import { Input } from '../../components/shadcn/input';
import { Textarea } from '../../components/shadcn/textarea';
import FormField from '@/components/ui/form-field';
import type { Option } from '../../types/performance';

type Plan = {
    id: number;
    employee: { name: string; own: boolean };
    title: string;
    status: string;
    summary: string | null;
    created_by_me: boolean;
    can: { update: boolean; agree: boolean };
};

type Props = {
    own_employee_id: number | null;
    employees: Option[];
    cycles: Option[];
    options: { item_types: string[]; item_statuses: string[]; priorities: string[] };
};

const planColumns: YajraColumn[] = [
    { data: 'plan', title: 'Plan', searchable: false, orderable: false },
];

const itemColumns: YajraColumn[] = [
    { data: 'area', title: 'Area', searchable: false, orderable: false },
    { data: 'step', title: 'Action', searchable: false, orderable: false },
    { data: 'type', title: 'Type', searchable: false, orderable: false },
    { data: 'target', title: 'Target', searchable: false, orderable: false },
    { data: 'state', title: 'Status', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

const recommendationColumns: YajraColumn[] = [
    { data: 'recommendation', title: 'Recommendation', searchable: false, orderable: false },
];

const words = (value: string) => value.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());

const asOptions = (values: string[]): Option[] =>
    values.map((value) => ({ value, label: words(value) }));

const planTone = (status: string) =>
    status === 'agreed' ? 'green' : status === 'draft' ? 'amber' : 'slate';

type ItemTarget = {
    planId: number;
    id?: number;
    area: string;
    text: string;
    kind: string;
    target: string;
    status: string;
};

export default function Development() {
    const props = usePage<Props>().props;
    const { employees, options } = props;

    const [newPlan, setNewPlan] = useState(false);
    const [recommend, setRecommend] = useState(false);
    const [recReload, setRecReload] = useState(0);
    const [planReload, setPlanReload] = useState(0);
    const [completing, setCompleting] = useState<number | null>(null);
    const [selected, setSelected] = useState<Plan | null>(null);

    const onPlanAction = useCallback((action: string, data: DOMStringMap) => {
        if (action === 'open-plan' && data.id) {
            setSelected({
                id: Number(data.id),
                title: data.title ?? '',
                status: data.status ?? 'draft',
                summary: data.summary || null,
                employee: {
                    name: data.employeeName ?? '',
                    own: data.own === '1',
                },
                created_by_me: data.createdByMe === '1',
                can: {
                    update: data.canUpdate === '1',
                    agree: data.canAgree === '1',
                },
            });
        }
    }, []);

    const onRecAction = useCallback((action: string, data: DOMStringMap) => {
        const id = Number(data.id);

        if (action === 'rec-accept' || action === 'rec-decline') {
            router.post(
                `/performance/development/recommendations/${id}/respond`,
                { accept: action === 'rec-accept' },
                {
                    preserveScroll: true,
                    onSuccess: () => setRecReload((n) => n + 1),
                },
            );
        }

        if (action === 'rec-complete') {
            setCompleting(id);
        }
    }, []);

    return (
        <PerformancePage
            section="development"
            title="Development"
            description="Development plans and training recommendations."
            actions={
                <Button onClick={() => setNewPlan(true)}>
                    <Plus aria-hidden /> New development plan
                </Button>
            }
        >
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                <div className="space-y-5">
                    <section
                        className="rounded-2xl border border-border bg-card p-6"
                        aria-labelledby="plans-title"
                    >
                        <h2 id="plans-title" className="mb-4 text-lg font-bold text-foreground">
                            Development plans
                        </h2>

                        <YajraTable
                            ajaxUrl="/performance/development/plans/data"
                            columns={planColumns}
                            order={null}
                            reloadKey={planReload}
                            variant="cards"
                            controls="paging"
                            itemsLabel="plans"
                            emptyMessage="No development plans yet."
                            onAction={onPlanAction}
                        />
                    </section>

                    {selected && (
                        <PlanCard
                            plan={selected}
                            options={options}
                            onClose={() => setSelected(null)}
                            onChanged={() => {
                                setPlanReload((n) => n + 1);
                                setSelected(null);
                            }}
                        />
                    )}
                </div>

                <section
                    className="rounded-2xl border border-border bg-card p-6"
                    aria-labelledby="training-title"
                >
                    <div className="mb-4 flex items-center justify-between gap-3">
                        <h2 id="training-title" className="text-lg font-bold text-foreground">
                            Training recommendations
                        </h2>

                        {employees.length > 0 && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setRecommend(true)}
                            >
                                Recommend training
                            </Button>
                        )}
                    </div>

                    <YajraTable
                        ajaxUrl="/performance/development/recommendations/data"
                        columns={recommendationColumns}
                        order={null}
                        reloadKey={recReload}
                        variant="cards"
                        controls="paging"
                        itemsLabel="recommendations"
                        emptyMessage="No training recommendations yet."
                        onAction={onRecAction}
                    />
                </section>
            </div>

            <NewPlanDialog
                open={newPlan}
                onClose={() => setNewPlan(false)}
                onDone={() => setPlanReload((n) => n + 1)}
            />

            <RecommendDialog
                open={recommend}
                onClose={() => setRecommend(false)}
                employees={employees}
                priorities={options.priorities}
                onDone={() => setRecReload((n) => n + 1)}
            />

            <CompleteDialog
                id={completing}
                onClose={() => setCompleting(null)}
                onDone={() => setRecReload((n) => n + 1)}
            />
        </PerformancePage>
    );
}

function PlanCard({
    plan,
    options,
    onClose,
    onChanged,
}: {
    plan: Plan;
    options: Props['options'];
    onClose: () => void;
    onChanged: () => void;
}) {
    const [reload, setReload] = useState(0);
    const [item, setItem] = useState<ItemTarget | null>(null);

    const onAction = useCallback(
        (action: string, data: DOMStringMap) => {
            if (action === 'item-edit') {
                setItem({
                    planId: plan.id,
                    id: Number(data.id),
                    area: data.area ?? '',
                    text: data.text ?? '',
                    kind: data.kind ?? 'training',
                    target: data.target ?? '',
                    status: data.status ?? 'planned',
                });
            }

            if (action === 'item-remove') {
                router.delete(
                    `/performance/development/plans/${plan.id}/items/${data.id}`,
                    {
                        preserveScroll: true,
                        onSuccess: () => setReload((n) => n + 1),
                    },
                );
            }
        },
        [plan.id],
    );

    return (
        <section className="rounded-2xl border border-border bg-card p-6" aria-label={plan.title}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <h2 className="text-lg font-bold text-foreground">Plan: {plan.title}</h2>

                <Button size="sm" variant="outline" onClick={onClose}>
                    Close
                </Button>
            </div>

            <div className="mt-2 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                <Badge tone={planTone(plan.status)}>{words(plan.status)}</Badge>
                <span>{plan.employee.own ? 'You' : plan.employee.name}</span>

                {plan.status === 'draft' && plan.created_by_me && (
                    <span>· Waiting for the other side to agree.</span>
                )}
            </div>

            {plan.summary && (
                <p className="mt-3 text-sm whitespace-pre-wrap text-foreground">
                    {plan.summary}
                </p>
            )}

            <div className="mt-4">
                <YajraTable
                    ajaxUrl={`/performance/development/plans/${plan.id}/items/data`}
                    columns={itemColumns}
                    order={null}
                    reloadKey={reload}
                    variant="table"
                    searchPlaceholder="Search plan actions"
                    emptyMessage="No actions in this plan yet."
                    onAction={onAction}
                />
            </div>

            {(plan.can.update || plan.can.agree) && (
                <div className="mt-4 flex flex-wrap gap-2">
                    {plan.can.update && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                setItem({
                                    planId: plan.id,
                                    area: '',
                                    text: '',
                                    kind: 'training',
                                    target: '',
                                    status: 'planned',
                                })
                            }
                        >
                            <Plus aria-hidden /> Add action
                        </Button>
                    )}

                    {plan.can.agree && (
                        <Button
                            size="sm"
                            onClick={() =>
                                router.post(
                                    `/performance/development/plans/${plan.id}/agree`,
                                    {},
                                    {
                                        preserveScroll: true,
                                        onSuccess: onChanged,
                                    },
                                )
                            }
                        >
                            Agree this plan
                        </Button>
                    )}
                </div>
            )}

            <ItemDialog
                target={item}
                types={options.item_types}
                statuses={options.item_statuses}
                onClose={() => setItem(null)}
                onDone={() => setReload((n) => n + 1)}
            />
        </section>
    );
}

function ItemDialog({
    target,
    types,
    statuses,
    onClose,
    onDone,
}: {
    target: ItemTarget | null;
    types: string[];
    statuses: string[];
    onClose: () => void;
    onDone: () => void;
}) {
    const form = useForm({
        area: '',
        action: '',
        item_type: 'training',
        target_date: '',
        status: 'planned',
    });

    const [seeded, setSeeded] = useState<ItemTarget | null>(null);

    if (target !== seeded) {
        setSeeded(target);

        form.setData({
            area: target?.area ?? '',
            action: target?.text ?? '',
            item_type: target?.kind ?? 'training',
            target_date: target?.target ?? '',
            status: target?.status ?? 'planned',
        });

        form.clearErrors();
    }

    const editing = target?.id !== undefined;

    const close = () => {
        form.clearErrors();
        onClose();
    };

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                onDone();
                close();
            },
        };

        form.transform((d) => ({
            ...d,
            target_date: d.target_date || null,
        }));

        if (editing) {
            form.put(
                `/performance/development/plans/${target.planId}/items/${target.id}`,
                options,
            );
        } else if (target) {
            form.post(
                `/performance/development/plans/${target.planId}/items`,
                options,
            );
        }
    };

    return (
        <FormDialog
            open={target !== null}
            title={editing ? 'Edit action' : 'Add action'}
            description="One concrete step of the plan: what skill, what to do and by when."
            confirmLabel={editing ? 'Save' : 'Add action'}
            confirmDisabled={form.processing}
            onCancel={close}
            onConfirm={submit}
        >
            <div className="space-y-4 pb-2">
                <FormField
                    label="Area (skill)"
                    htmlFor="item-area"
                    required={!editing}
                    error={form.errors.area}
                >
                    <Input
                        id="item-area"
                        value={form.data.area}
                        onChange={(e) => form.setData('area', e.target.value)}
                        aria-invalid={!!form.errors.area}
                    />
                </FormField>

                <FormField
                    label="Action"
                    htmlFor="item-action"
                    required={!editing}
                    error={form.errors.action}
                >
                    <Input
                        id="item-action"
                        value={form.data.action}
                        onChange={(e) => form.setData('action', e.target.value)}
                        aria-invalid={!!form.errors.action}
                    />
                </FormField>

                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Type"
                        htmlFor="item-type"
                        required={!editing}
                        error={form.errors.item_type}
                    >
                        <SelectBox
                            id="item-type"
                            value={form.data.item_type}
                            onChange={(v) => form.setData('item_type', v)}
                            options={asOptions(types)}
                        />
                    </FormField>

                    <FormField label="Target date" htmlFor="item-target" error={form.errors.target_date}>
                        <Input
                            id="item-target"
                            type="date"
                            value={form.data.target_date}
                            onChange={(e) => form.setData('target_date', e.target.value)}
                        />
                    </FormField>
                </div>

                {editing && (
                    <FormField label="Status" htmlFor="item-status" error={form.errors.status}>
                        <SelectBox
                            id="item-status"
                            value={form.data.status}
                            onChange={(v) => form.setData('status', v)}
                            options={statuses.map((s) => ({
                                value: s,
                                label: s === 'planned' ? 'Not started' : words(s),
                            }))}
                        />
                    </FormField>
                )}
            </div>
        </FormDialog>
    );
}

function NewPlanDialog({
    open,
    onClose,
    onDone,
}: {
    open: boolean;
    onClose: () => void;
    onDone: () => void;
}) {
    const { own_employee_id, employees, cycles } = usePage<Props>().props;

    const form = useForm({
        employee_profile_id: own_employee_id === null ? '' : String(own_employee_id),
        performance_cycle_id: '',
        title: '',
        summary: '',
    });

    const plan = (form.errors as Record<string, string>).plan;

    const close = () => {
        form.clearErrors();
        onClose();
    };

    return (
        <FormDialog
            open={open}
            title="New development plan"
            description="The other side (employee or manager) needs to agree it."
            confirmLabel="Create plan"
            confirmDisabled={form.processing}
            onCancel={close}
            onConfirm={() => {
                form.transform((d) => ({
                    ...d,
                    performance_cycle_id: d.performance_cycle_id || null,
                }));

                form.post('/performance/development/plans', {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset('title', 'summary');
                        onDone();
                        onClose();
                    },
                });
            }}
        >
            <div className="space-y-4 pb-2">
                <FormField
                    label="For"
                    htmlFor="plan-emp"
                    required
                    error={form.errors.employee_profile_id}
                >
                    <SelectBox
                        id="plan-emp"
                        value={form.data.employee_profile_id}
                        onChange={(v) => form.setData('employee_profile_id', v)}
                        options={[
                            ...(own_employee_id !== null
                                ? [{ value: String(own_employee_id), label: 'Me' }]
                                : []),
                            ...employees,
                        ]}
                        placeholder="Choose a person"
                    />
                </FormField>

                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Title"
                        htmlFor="plan-title"
                        required
                        error={form.errors.title}
                    >
                        <Input
                            id="plan-title"
                            value={form.data.title}
                            onChange={(e) => form.setData('title', e.target.value)}
                            aria-invalid={!!form.errors.title}
                        />
                    </FormField>

                    <FormField label="Cycle" htmlFor="plan-cycle" error={form.errors.performance_cycle_id}>
                        <SelectBox
                            id="plan-cycle"
                            value={form.data.performance_cycle_id}
                            onChange={(v) => form.setData('performance_cycle_id', v)}
                            options={cycles}
                            allowEmpty
                            placeholder="No cycle"
                        />
                    </FormField>
                </div>

                <FormField label="Summary" htmlFor="plan-summary" error={form.errors.summary}>
                    <Textarea
                        id="plan-summary"
                        rows={3}
                        value={form.data.summary}
                        onChange={(e) => form.setData('summary', e.target.value)}
                    />
                </FormField>

                {plan && (
                    <p role="alert" className="text-sm text-destructive">
                        {plan}
                    </p>
                )}
            </div>
        </FormDialog>
    );
}

function RecommendDialog({
    open,
    onClose,
    employees,
    priorities,
    onDone,
}: {
    open: boolean;
    onClose: () => void;
    employees: Option[];
    priorities: string[];
    onDone: () => void;
}) {
    const form = useForm({
        employee_profile_id: '',
        title: '',
        provider: '',
        rationale: '',
        priority: 'medium',
    });

    const close = () => {
        form.clearErrors();
        onClose();
    };

    return (
        <FormDialog
            open={open}
            title="Recommend training"
            description="The person can accept or decline. Accepted training is added to their training record once completed."
            confirmLabel="Recommend training"
            confirmDisabled={form.processing}
            onCancel={close}
            onConfirm={() =>
                form.post('/performance/development/recommendations', {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset();
                        onDone();
                        onClose();
                    },
                })
            }
        >
            <div className="space-y-4 pb-2">
                <FormField
                    label="For"
                    htmlFor="rec-emp"
                    required
                    error={form.errors.employee_profile_id}
                >
                    <SelectBox
                        id="rec-emp"
                        value={form.data.employee_profile_id}
                        onChange={(v) => form.setData('employee_profile_id', v)}
                        options={employees}
                        placeholder="Choose a person"
                    />
                </FormField>

                <div className="grid gap-4 sm:grid-cols-3">
                    <FormField
                        label="Training"
                        htmlFor="rec-title"
                        required
                        error={form.errors.title}
                    >
                        <Input
                            id="rec-title"
                            value={form.data.title}
                            onChange={(e) => form.setData('title', e.target.value)}
                            aria-invalid={!!form.errors.title}
                        />
                    </FormField>

                    <FormField
                        label="Priority"
                        htmlFor="rec-priority"
                        required
                        error={form.errors.priority}
                    >
                        <SelectBox
                            id="rec-priority"
                            value={form.data.priority}
                            onChange={(v) => form.setData('priority', v)}
                            options={asOptions(priorities)}
                        />
                    </FormField>
                </div>

                <FormField label="Provider" htmlFor="rec-provider" error={form.errors.provider}>
                    <Input
                        id="rec-provider"
                        value={form.data.provider}
                        onChange={(e) => form.setData('provider', e.target.value)}
                    />
                </FormField>

                <FormField label="Why" htmlFor="rec-why" error={form.errors.rationale}>
                    <Textarea
                        id="rec-why"
                        rows={3}
                        value={form.data.rationale}
                        onChange={(e) => form.setData('rationale', e.target.value)}
                    />
                </FormField>
            </div>
        </FormDialog>
    );
}

function CompleteDialog({
    id,
    onClose,
    onDone,
}: {
    id: number | null;
    onClose: () => void;
    onDone: () => void;
}) {
    const form = useForm({ completed_on: '' });

    return (
        <FormDialog
            open={id !== null}
            title="Mark training completed"
            description="It is added to your training record."
            confirmLabel="Mark completed"
            confirmDisabled={form.processing || form.data.completed_on === ''}
            onCancel={onClose}
            onConfirm={() =>
                form.post(`/performance/development/recommendations/${id}/complete`, {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset();
                        onDone();
                        onClose();
                    },
                })
            }
        >
            <FormField
                label="Completed on"
                htmlFor="rec-done"
                required
                error={form.errors.completed_on}
            >
                <Input
                    id="rec-done"
                    type="date"
                    value={form.data.completed_on}
                    onChange={(e) => form.setData('completed_on', e.target.value)}
                />
            </FormField>
        </FormDialog>
    );
}
