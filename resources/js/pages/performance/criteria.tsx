
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useCallback, useState } from 'react';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import FormDialog from '../../components/performance/form-dialog';
import PerformancePage from '../../components/performance/performance-page';
import FormField from '@/components/ui/form-field';
import { Button } from '../../components/shadcn/button';
import { Input } from '../../components/shadcn/input';
import { Label } from '../../components/shadcn/label';
import { Switch } from '../../components/shadcn/switch';

type Criterion = {
    id: number;
    name: string;
    description: string | null;
    sort_order: number;
    is_active: boolean;
    applies_to_self: boolean;
};

type Props = {
    criteria: Criterion[];
    rating_labels: Record<string, string>;
};

const columns: YajraColumn[] = [
    { data: 'criterion', title: 'Criterion', searchable: false, orderable: false },
    { data: 'details', title: 'Description', searchable: false, orderable: false },
    { data: 'self', title: 'Self-assessment', searchable: false, orderable: false },
    { data: 'state', title: 'Status', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

export default function Criteria() {
    const { criteria, rating_labels } = usePage<Props>().props;
    const [reload, setReload] = useState(0);
    const [editing, setEditing] = useState<Criterion | 'new' | null>(null);

    const save = useCallback(
        (c: Criterion, changes: Partial<Criterion>) =>
            router.put(
                `/performance/criteria/${c.id}`,
                {
                    name: c.name,
                    description: c.description,
                    is_active: c.is_active,
                    applies_to_self: c.applies_to_self,
                    sort_order: c.sort_order,
                    ...changes,
                },
                {
                    preserveScroll: true,
                    onSuccess: () => setReload((n) => n + 1),
                },
            ),
        [],
    );

    const onAction = useCallback(
        (action: string, data: DOMStringMap) => {
            const criterion = criteria.find((c) => c.id === Number(data.id));

            if (!criterion) return;

            if (action === 'criterion-edit') setEditing(criterion);
            if (action === 'criterion-self') save(criterion, { applies_to_self: !criterion.applies_to_self });
            if (action === 'criterion-active') save(criterion, { is_active: !criterion.is_active });
        },
        [criteria, save],
    );

    return (
        <PerformancePage
            section="criteria"
            crumb="Criteria"
            title="Rating criteria"
            description="Used on every assessment. Ratings use one 1–5 scale. Criteria are switched off, never deleted, so past ratings keep their meaning."
            actions={
                <Button onClick={() => setEditing('new')}>
                    <Plus aria-hidden /> New criterion
                </Button>
            }
        >
            <YajraTable
                ajaxUrl="/performance/criteria/data"
                columns={columns}
                order={null}
                reloadKey={reload}
                variant="table"
                searchPlaceholder="Search criteria"
                emptyMessage="No criteria yet."
                onAction={onAction}
            />

            <section className="rounded-2xl border border-border bg-card p-6" aria-labelledby="scale-title">
                <h2 id="scale-title" className="mb-3 text-lg font-bold text-foreground">
                    Rating scale
                </h2>

                <ul className="space-y-2">
                    {Object.entries(rating_labels).map(([score, label]) => (
                        <li
                            key={score}
                            className="flex items-center justify-between rounded-lg bg-muted/60 px-4 py-2.5 text-sm"
                        >
                            <strong className="font-bold">{score}</strong>
                            <span>{label}</span>
                        </li>
                    ))}
                </ul>
            </section>

            <CriterionDialog
                target={editing}
                onClose={() => setEditing(null)}
                onSaved={() => setReload((n) => n + 1)}
                onSave={save}
            />
        </PerformancePage>
    );
}

function CriterionDialog({
    target,
    onClose,
    onSaved,
    onSave,
}: {
    target: Criterion | 'new' | null;
    onClose: () => void;
    onSaved: () => void;
    onSave: (c: Criterion, changes: Partial<Criterion>) => void;
}) {
    const isNew = target === 'new';
    const existing = target !== null && target !== 'new' ? target : null;

    const form = useForm({
        name: '',
        description: '',
        applies_to_self: true,
    });

    const [seeded, setSeeded] = useState<Criterion | 'new' | null>(null);

    // Fill the form when a different criterion is opened.
    if (target !== seeded) {
        setSeeded(target);
        form.setData({
            name: existing?.name ?? '',
            description: existing?.description ?? '',
            applies_to_self: existing?.applies_to_self ?? true,
        });
        form.clearErrors();
    }

    const close = () => {
        form.reset();
        onClose();
    };

    const submit = () => {
        if (existing) {
            onSave(existing, {
                name: form.data.name,
                description: form.data.description || null,
                applies_to_self: form.data.applies_to_self,
            });

            close();
            return;
        }

        form.post('/performance/criteria', {
            preserveScroll: true,
            onSuccess: () => {
                onSaved();
                close();
            },
        });
    };

    return (
        <FormDialog
            open={target !== null}
            title={isNew ? 'New criterion' : 'Edit criterion'}
            description="Managers rate it on the 1–5 scale. Switch it off later instead of deleting it."
            confirmLabel={isNew ? 'Add criterion' : 'Save'}
            confirmDisabled={form.processing || form.data.name.trim() === ''}
            onCancel={close}
            onConfirm={submit}
        >
            <div className="space-y-4 pb-2">
                <FormField
                    label="Name"
                    htmlFor="crit-name"
                    error={form.errors.name}
                    required
                >
                    <Input
                        id="crit-name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        aria-invalid={!!form.errors.name}
                    />
                </FormField>

                <FormField
                    label="Description"
                    htmlFor="crit-desc"
                    error={form.errors.description}
                >
                    <Input
                        id="crit-desc"
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                    />
                </FormField>

                <div className="flex items-center gap-3">
                    <Switch
                        id="crit-self"
                        checked={form.data.applies_to_self}
                        onCheckedChange={(checked) => form.setData('applies_to_self', checked)}
                    />

                    <Label htmlFor="crit-self" className="mb-0">
                        Include in self-assessment
                    </Label>
                </div>
            </div>
        </FormDialog>
    );
}
