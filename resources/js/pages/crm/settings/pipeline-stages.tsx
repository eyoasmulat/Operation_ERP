import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Power } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';
import { Switch } from '../../../components/shadcn/switch';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import InputError from '../../../components/ui/input-error';
import AppLayout from '../../../layouts/app-layout';
import type { PipelineStageRow } from '../../../types/crm';

type Props = {
    stages: PipelineStageRow[];
    colors?: Record<string, { hex: string; label: string }>;
};

const badgeBase = 'inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium';
const wonBadge = `${badgeBase} border-emerald-200 bg-emerald-50 text-emerald-800`;
const lostBadge = `${badgeBase} border-red-200 bg-red-50 text-red-800`;
const activeBadge = `${badgeBase} border-emerald-200 bg-emerald-50 text-emerald-800`;
const inactiveBadge = `${badgeBase} border-border bg-background text-muted-foreground`;
const orderButton =
    'flex h-7 w-7 items-center justify-center rounded-md border border-border text-sm text-muted-foreground hover:bg-background disabled:cursor-not-allowed disabled:opacity-40';

export default function PipelineStagesSettings({ stages, colors = {} }: Props) {
    const { props } = usePage<{ auth?: { permissions?: string[] }; errors?: Record<string, string> }>();
    const canManage = (props.auth?.permissions ?? []).includes('crm_settings.manage');
    const errors = props.errors ?? {};

    const [list, setList] = useState(stages);
    const [editingStage, setEditingStage] = useState<PipelineStageRow | null>(null);

    useEffect(() => {
        setList(stages);
    }, [stages]);

    const colorEntries = Object.entries(colors);

    const create = useForm({
        name: '',
        slug: '',
        win_probability: '10',
        is_won: false,
        is_lost: false,
        color: 'slate',
    });

    const editForm = useForm({
        name: '',
        win_probability: 10,
        is_won: false,
        is_lost: false,
        color: 'slate',
        is_active: true,
    });

    function openEdit(stage: PipelineStageRow) {
        setEditingStage(stage);
        editForm.setData({
            name: stage.name,
            win_probability: stage.win_probability,
            is_won: stage.is_won,
            is_lost: stage.is_lost,
            color: stage.color || 'slate',
            is_active: stage.is_active,
        });
    }

    function submitEdit(e: FormEvent) {
        e.preventDefault();
        if (!editingStage) return;
        editForm.patch(`/crm/settings/pipeline-stages/${editingStage.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingStage(null),
        });
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        create.post('/crm/settings/pipeline-stages', {
            preserveScroll: true,
            onSuccess: () => create.reset(),
        });
    }

    function move(index: number, direction: -1 | 1) {
        const target = index + direction;

        if (target < 0 || target >= list.length) {
            return;
        }

        const next = [...list];
        [next[index], next[target]] = [next[target], next[index]];
        setList(next);

        router.patch(
            '/crm/settings/pipeline-stages/reorder',
            { stage_ids: next.map((stage) => stage.id) },
            { preserveScroll: true },
        );
    }

    function toggleActive(stage: PipelineStageRow) {
        router.patch(
            `/crm/settings/pipeline-stages/${stage.id}`,
            { is_active: !stage.is_active },
            { preserveScroll: true },
        );
    }

    function toggleTransition(fromStage: PipelineStageRow, toStage: PipelineStageRow, allowed: boolean) {
        router.patch(
            '/crm/settings/pipeline-stage-transitions',
            { from_stage_id: fromStage.id, to_stage_id: toStage.id, allowed },
            { preserveScroll: true },
        );
    }

    const orderError = errors.stage_ids;
    const activeError = errors.is_active;
    const transitionError = errors.from_stage_id ?? errors.to_stage_id;

    return (
        <>
            <Head title="Pipeline stages" />
            <PageHeader
                breadcrumbs={[
                    { label: "CRM", href: "/crm/opportunities" },
                    { label: "Opportunities", href: "/crm/opportunities" },
                    { label: "Pipeline Stages" },
                ]}
                title="Pipeline stages"
                description="Create, order and activate the stages opportunities move through, and choose which moves are allowed."
            />
            <ModuleSubnav module="opportunities" />
            <FlashMessage />

            <div className="space-y-6">
                <section className="overflow-hidden rounded-xl bg-card border border-border">
                    <table className="min-w-full divide-y divide-border text-sm">
                        <thead className="bg-background text-left text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 font-medium">Order</th>
                                <th className="px-4 py-3 font-medium">Stage</th>
                                <th className="px-4 py-3 font-medium">Win %</th>
                                <th className="px-4 py-3 font-medium">Flags</th>
                                <th className="px-4 py-3 font-medium">
                                    Status
                                </th>
                                {canManage && (
                                    <th className="px-4 py-3 font-medium">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {list.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-6 text-muted-foreground"
                                    >
                                        No stages yet.
                                    </td>
                                </tr>
                            )}
                            {list.map((stage, index) => (
                                <tr key={stage.id}>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {index + 1}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-2">
                                            <span
                                                className="inline-block h-3 w-3 rounded-full shrink-0 border border-black/10"
                                                style={{
                                                    backgroundColor:
                                                        colors[
                                                            stage.color ||
                                                                "slate"
                                                        ]?.hex || "#64748B",
                                                }}
                                                title={`Color: ${stage.color || "slate"}`}
                                            />
                                            <span className="font-medium text-foreground">
                                                {stage.name}
                                            </span>
                                            <span className="font-mono text-xs text-muted-foreground">
                                                {stage.slug}
                                            </span>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        {stage.win_probability}%
                                    </td>
                                    <td className="px-4 py-3">
                                        <span className="inline-flex flex-wrap gap-1">
                                            {stage.is_won && (
                                                <span className={wonBadge}>
                                                    Won
                                                </span>
                                            )}
                                            {stage.is_lost && (
                                                <span className={lostBadge}>
                                                    Lost
                                                </span>
                                            )}
                                            {!stage.is_won &&
                                                !stage.is_lost && (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3">
                                        <span
                                            className={
                                                stage.is_active
                                                    ? activeBadge
                                                    : inactiveBadge
                                            }
                                        >
                                            {stage.is_active
                                                ? "Active"
                                                : "Inactive"}
                                        </span>
                                    </td>
                                    {canManage && (
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    className={orderButton}
                                                    disabled={index === 0}
                                                    aria-label={`Move ${stage.name} up`}
                                                    onClick={() =>
                                                        move(index, -1)
                                                    }
                                                >
                                                    ↑
                                                </button>
                                                <button
                                                    type="button"
                                                    className={orderButton}
                                                    disabled={
                                                        index ===
                                                        list.length - 1
                                                    }
                                                    aria-label={`Move ${stage.name} down`}
                                                    onClick={() =>
                                                        move(index, 1)
                                                    }
                                                >
                                                    ↓
                                                </button>
                                                <button
                                                    type="button"
                                                    className={orderButton}
                                                    aria-label={`Edit ${stage.name}`}
                                                    onClick={() =>
                                                        openEdit(stage)
                                                    }
                                                >
                                                    <Pencil className="h-3.5 w-3.5" />
                                                </button>
                                                <Button
                                                    variant="secondary"
                                                    className="h-7 px-3 text-xs"
                                                    onClick={() =>
                                                        toggleActive(stage)
                                                    }
                                                >
                                                    {stage.is_active ? (
                                                        <Power
                                                            className={`h-3.5 w-3.5 ${stage.is_active ? "text-blue-500" : "text-rose-500"}`}
                                                        />
                                                    ) : (
                                                        <Power
                                                            className={`h-3.5 w-3.5 ${stage.is_active ? "text-blue-500" : "text-rose-500"}`}
                                                        />
                                                    )}
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                <InputError message={orderError ?? activeError} />

                {canManage && (
                    <form
                        onSubmit={submit}
                        className="space-y-4 rounded-2xl border border-border bg-card p-6"
                    >
                        <h2 className="text-base font-semibold text-foreground">
                            Add stage
                        </h2>
                        <div className="grid gap-4 md:grid-cols-4">
                            <FormField
                                label="Name"
                                htmlFor="stage_name"
                                required
                                error={create.errors.name}
                            >
                                <Input
                                    id="stage_name"
                                    value={create.data.name}
                                    onChange={(e) =>
                                        create.setData("name", e.target.value)
                                    }
                                />
                            </FormField>
                            <FormField
                                label="Slug"
                                htmlFor="stage_slug"
                                required
                                error={create.errors.slug}
                            >
                                <Input
                                    id="stage_slug"
                                    value={create.data.slug}
                                    onChange={(e) =>
                                        create.setData("slug", e.target.value)
                                    }
                                    placeholder="e.g. discovery"
                                />
                            </FormField>
                            <FormField
                                label="Win probability (%)"
                                htmlFor="stage_win_probability"
                                required
                                error={create.errors.win_probability}
                            >
                                <Input
                                    id="stage_win_probability"
                                    type="number"
                                    min={0}
                                    max={100}
                                    value={create.data.win_probability}
                                    onChange={(e) =>
                                        create.setData(
                                            "win_probability",
                                            e.target.value,
                                        )
                                    }
                                />
                            </FormField>
                            <div className="space-y-1.5">
                                <label className="text-sm font-medium">
                                    Color
                                </label>
                                <Select
                                    value={create.data.color}
                                    onValueChange={(val) =>
                                        create.setData("color", val)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {colorEntries.map(([name, conf]) => (
                                            <SelectItem key={name} value={name}>
                                                <div className="flex items-center gap-2">
                                                    <span
                                                        className="h-3 w-3 rounded-full border border-black/10"
                                                        style={{
                                                            backgroundColor:
                                                                conf.hex,
                                                        }}
                                                    />
                                                    <span>{conf.label}</span>
                                                </div>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-4">
                            <label className="inline-flex items-center gap-2 text-sm text-foreground">
                                <input
                                    type="checkbox"
                                    checked={create.data.is_won}
                                    onChange={(e) => {
                                        const checked = e.target.checked;
                                        create.setData({
                                            ...create.data,
                                            is_won: checked,
                                            is_lost: checked
                                                ? false
                                                : create.data.is_lost,
                                            win_probability: checked
                                                ? "100"
                                                : create.data.win_probability,
                                        });
                                    }}
                                />
                                Won stage
                            </label>
                            <label className="inline-flex items-center gap-2 text-sm text-foreground">
                                <input
                                    type="checkbox"
                                    checked={create.data.is_lost}
                                    onChange={(e) => {
                                        const checked = e.target.checked;
                                        create.setData({
                                            ...create.data,
                                            is_lost: checked,
                                            is_won: checked
                                                ? false
                                                : create.data.is_won,
                                            win_probability: checked
                                                ? "0"
                                                : create.data.win_probability,
                                        });
                                    }}
                                />
                                Lost stage
                            </label>
                        </div>
                        <InputError
                            message={
                                create.errors.is_won ?? create.errors.is_lost
                            }
                        />
                        <div className="flex justify-end">
                            <Button type="submit" loading={create.processing}>
                                Create stage
                            </Button>
                        </div>
                    </form>
                )}

                {list.length > 1 && (
                    <section className="rounded-2xl border border-border bg-card p-6">
                        <h2 className="text-base font-semibold text-foreground">
                            Allowed transitions
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Opportunities may only move along a checked path.
                            Unchecked moves are rejected when someone tries to
                            move a deal.
                        </p>
                        <div className="mt-4 overflow-x-auto">
                            <table className="min-w-full divide-y divide-border text-sm">
                                <thead className="bg-background text-left text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            From \ To
                                        </th>
                                        {list.map((to) => (
                                            <th
                                                key={to.id}
                                                className="px-4 py-3 text-center font-medium"
                                            >
                                                {to.name}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {list.map((from) => (
                                        <tr key={from.id}>
                                            <th
                                                scope="row"
                                                className="px-4 py-3 text-left font-medium text-foreground"
                                            >
                                                {from.name}
                                            </th>
                                            {list.map((to) => {
                                                const diagonal =
                                                    from.id === to.id;
                                                const checked =
                                                    from.allowed_next_stages.some(
                                                        (next) =>
                                                            next.id === to.id,
                                                    );

                                                return (
                                                    <td
                                                        key={to.id}
                                                        className="px-4 py-3 text-center"
                                                    >
                                                        {diagonal ? (
                                                            <span
                                                                className="text-muted-foreground"
                                                                aria-hidden="true"
                                                            >
                                                                —
                                                            </span>
                                                        ) : (
                                                            <input
                                                                type="checkbox"
                                                                className="h-4 w-4"
                                                                checked={
                                                                    checked
                                                                }
                                                                disabled={
                                                                    !canManage
                                                                }
                                                                aria-label={`Allow ${from.name} to ${to.name}`}
                                                                onChange={(e) =>
                                                                    toggleTransition(
                                                                        from,
                                                                        to,
                                                                        e.target
                                                                            .checked,
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <InputError message={transitionError} />
                    </section>
                )}

                {/* Edit Stage Dialog */}
                <Dialog
                    open={editingStage !== null}
                    onOpenChange={(open) => !open && setEditingStage(null)}
                >
                    <DialogContent className="sm:max-w-[480px]">
                        <form onSubmit={submitEdit}>
                            <DialogHeader>
                                <DialogTitle>Edit Pipeline Stage</DialogTitle>
                                <DialogDescription>
                                    Update stage details, win probability,
                                    color, or status.
                                </DialogDescription>
                            </DialogHeader>

                            <div className="space-y-4 py-4">
                                <div className="space-y-1.5">
                                    <label className="text-sm font-medium">
                                        Stage Name
                                    </label>
                                    <Input
                                        required
                                        value={editForm.data.name}
                                        onChange={(e) =>
                                            editForm.setData(
                                                "name",
                                                e.target.value,
                                            )
                                        }
                                    />
                                    {editForm.errors.name && (
                                        <p className="text-xs text-destructive">
                                            {editForm.errors.name}
                                        </p>
                                    )}
                                </div>

                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1.5">
                                        <label className="text-sm font-medium">
                                            Win Probability (%)
                                        </label>
                                        <Input
                                            type="number"
                                            min={0}
                                            max={100}
                                            required
                                            value={
                                                editForm.data.win_probability
                                            }
                                            onChange={(e) =>
                                                editForm.setData(
                                                    "win_probability",
                                                    parseInt(
                                                        e.target.value,
                                                        10,
                                                    ) || 0,
                                                )
                                            }
                                        />
                                        {editForm.errors.win_probability && (
                                            <p className="text-xs text-destructive">
                                                {
                                                    editForm.errors
                                                        .win_probability
                                                }
                                            </p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label className="text-sm font-medium">
                                            Color
                                        </label>
                                        <Select
                                            value={editForm.data.color}
                                            onValueChange={(val) =>
                                                editForm.setData("color", val)
                                            }
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {colorEntries.map(
                                                    ([name, conf]) => (
                                                        <SelectItem
                                                            key={name}
                                                            value={name}
                                                        >
                                                            <div className="flex items-center gap-2">
                                                                <span
                                                                    className="h-3 w-3 rounded-full border border-black/10"
                                                                    style={{
                                                                        backgroundColor:
                                                                            conf.hex,
                                                                    }}
                                                                />
                                                                <span>
                                                                    {conf.label}
                                                                </span>
                                                            </div>
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                </div>

                                <div className="flex flex-wrap gap-4 pt-1">
                                    <label className="inline-flex items-center gap-2 text-sm text-foreground">
                                        <input
                                            type="checkbox"
                                            checked={editForm.data.is_won}
                                            onChange={(e) => {
                                                const checked =
                                                    e.target.checked;
                                                editForm.setData({
                                                    ...editForm.data,
                                                    is_won: checked,
                                                    is_lost: checked
                                                        ? false
                                                        : editForm.data.is_lost,
                                                    win_probability: checked
                                                        ? 100
                                                        : editForm.data
                                                              .win_probability,
                                                });
                                            }}
                                        />
                                        Won stage
                                    </label>
                                    <label className="inline-flex items-center gap-2 text-sm text-foreground">
                                        <input
                                            type="checkbox"
                                            checked={editForm.data.is_lost}
                                            onChange={(e) => {
                                                const checked =
                                                    e.target.checked;
                                                editForm.setData({
                                                    ...editForm.data,
                                                    is_lost: checked,
                                                    is_won: checked
                                                        ? false
                                                        : editForm.data.is_won,
                                                    win_probability: checked
                                                        ? 0
                                                        : editForm.data
                                                              .win_probability,
                                                });
                                            }}
                                        />
                                        Lost stage
                                    </label>
                                </div>
                                <InputError
                                    message={
                                        editForm.errors.is_won ??
                                        editForm.errors.is_lost
                                    }
                                />

                                <div className="flex items-center justify-between rounded-lg border p-3">
                                    <div>
                                        <p className="text-sm font-medium">
                                            Active Stage
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Inactive stages cannot have
                                            opportunities moved to them.
                                        </p>
                                    </div>
                                    <Switch
                                        checked={editForm.data.is_active}
                                        onCheckedChange={(checked) =>
                                            editForm.setData(
                                                "is_active",
                                                checked,
                                            )
                                        }
                                    />
                                </div>
                                {editForm.errors.is_active && (
                                    <p className="text-xs text-destructive">
                                        {editForm.errors.is_active}
                                    </p>
                                )}
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setEditingStage(null)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={editForm.processing}
                                >
                                    Save Changes
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

PipelineStagesSettings.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
