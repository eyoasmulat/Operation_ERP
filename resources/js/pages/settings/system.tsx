import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import {
    Badge,
    Card,
    ConfirmationModal,
    Field,
    inputClass,
    linkButton,
    primaryButton,
} from '@/components/access/ui';
import { cn } from '@/lib/utils';

type Scalar = string | number | boolean;
type Value = Scalar | Array<string | number>;
type Option = { value: string | number; label: string };

type SettingRow = {
    key: string;
    label: string;
    description: string;
    hint: string | null;
    type: 'string' | 'email' | 'integer' | 'boolean' | 'select' | 'multiselect';
    value: Value;
    default: Value;
    options: Option[];
    min: number | null;
    max: number | null;
    unit: string | null;
    max_length: number | null;
    sensitive: boolean;
    customized: boolean;
    updated_at: string | null;
    updated_by: string | null;
};

type Section = {
    label: string;
    groups: { key: string; label: string; customized: number }[];
};

type HealthCheck = {
    key: string;
    label: string;
    status: 'ok' | 'warn' | 'fail' | 'info';
    detail: string;
};

type Props = {
    sections: Section[];
    group: { key: string; label: string; description: string; section: string };
    settings: SettingRow[];
    health: { environment: Record<string, string>; checks: HealthCheck[] } | null;
    revision: number;
    can_update: boolean;
    server_upload_limit_kb: number;
};

type Errors = Record<string, string>;

const sameValue = (a: Value, b: Value) => JSON.stringify(a) === JSON.stringify(b);

function describe(row: SettingRow, value: Value): string {
    if (row.type === 'boolean') {
        return value ? 'On' : 'Off';
    }

    if (Array.isArray(value)) {
        return value
            .map((item) => row.options.find((o) => String(o.value) === String(item))?.label ?? String(item))
            .join(', ');
    }

    const label = row.options.find((o) => String(o.value) === String(value))?.label ?? String(value);

    return row.unit ? `${label} ${row.unit}` : label;
}

function formatWhen(iso: string | null): string {
    return iso === null ? '' : new Date(iso).toLocaleString();
}

export default function SystemSettings() {
    const props = usePage<Props>().props;

    return (
        <AccessShell
            title="System settings"
            description="Company-wide configuration. Changes apply immediately and are attributed to the person who made them."
        >
            <div className="grid gap-6 lg:grid-cols-[250px_minmax(0,1fr)]">
                <GroupNav sections={props.sections} active={props.group.key} />

                {props.group.key === 'status' && props.health ? (
                    <StatusPanel health={props.health} description={props.group.description} />
                ) : (
                    <GroupForm key={`${props.group.key}-${props.revision}`} {...props} />
                )}
            </div>
        </AccessShell>
    );
}

function GroupNav({ sections, active }: { sections: Section[]; active: string }) {
    return (
        <nav aria-label="Settings sections" className="space-y-5 self-start lg:sticky lg:top-20">
            {sections.map((section) => (
                <div key={section.label}>
                    <p className="mb-1.5 px-2.5 text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                        {section.label}
                    </p>
                    <div className="space-y-0.5">
                        {section.groups.map((group) => (
                            <Link
                                key={group.key}
                                href={`/settings/system/${group.key}`}
                                aria-current={group.key === active ? 'page' : undefined}
                                className={cn(
                                    'flex h-10 items-center justify-between rounded-[10px] px-2.5 text-sm font-medium transition-colors',
                                    group.key === active
                                        ? 'bg-secondary font-semibold text-primary'
                                        : 'text-[#33466b] hover:bg-muted hover:text-foreground',
                                )}
                            >
                                <span className="truncate">{group.label}</span>
                                {group.customized > 0 && (
                                    <span
                                        className="ml-2 rounded-full bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary"
                                        title={`${group.customized} customized`}
                                    >
                                        {group.customized}
                                    </span>
                                )}
                            </Link>
                        ))}
                    </div>
                </div>
            ))}

            <Link href="/notifications/settings" className={cn(linkButton, 'block px-2.5')}>
                Notification rules &rarr;
            </Link>
        </nav>
    );
}

function GroupForm({ group, settings, can_update, server_upload_limit_kb }: Props) {
    const initial = useMemo(
        () => Object.fromEntries(settings.map((row) => [row.key, row.value])) as Record<string, Value>,
        [settings],
    );
    const [values, setValues] = useState<Record<string, Value>>(initial);
    const [errors, setErrors] = useState<Errors>({});
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const [confirm, setConfirm] = useState<'save' | 'reset' | null>(null);

    const changed = settings.filter((row) => !sameValue(values[row.key], initial[row.key]));
    const customizedCount = settings.filter((row) => row.customized).length;
    const needsConfirm = changed.some((row) => row.sensitive);
    const isNumbering = group.key === 'numbering';

    function setValue(key: string, value: Value) {
        setValues((current) => ({ ...current, [key]: value }));
        setErrors((current) => {
            const next = { ...current };
            delete next[`settings.${key}`];

            return next;
        });
    }

    function save() {
        setConfirm(null);
        setProcessing(true);
        router.put(
            `/settings/system/${group.key}`,
            {
                settings: Object.fromEntries(changed.map((row) => [row.key, values[row.key]])),
                reason: reason.trim() === '' ? null : reason.trim(),
            },
            {
                preserveScroll: true,
                onError: (serverErrors) => setErrors(serverErrors as Errors),
                onFinish: () => setProcessing(false),
            },
        );
    }

    function reset(keys: string[] | null) {
        setConfirm(null);
        setProcessing(true);
        router.post(
            `/settings/system/${group.key}/reset`,
            { keys, reason: reason.trim() === '' ? null : reason.trim() },
            { preserveScroll: true, onFinish: () => setProcessing(false) },
        );
    }

    const errorFor = (key: string) => errors[`settings.${key}`];
    const generalError = errors.settings ?? errors.keys ?? errors.reason;

    return (
        <div className="space-y-5">
            <Card title={group.label} description={group.description}>
                {!can_update && (
                    <p className="mb-4 rounded-xl bg-muted px-4 py-3 text-sm text-muted-foreground">
                        You can view these settings but not change them.
                    </p>
                )}

                {generalError && (
                    <p role="alert" className="mb-4 rounded-xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                        {generalError}
                    </p>
                )}

                {isNumbering ? (
                    <NumberingTable
                        settings={settings}
                        values={values}
                        errorFor={errorFor}
                        onChange={setValue}
                        disabled={!can_update}
                    />
                ) : (
                    <div className="divide-y divide-border">
                        {settings.map((row) => (
                            <SettingField
                                key={row.key}
                                row={row}
                                value={values[row.key]}
                                error={errorFor(row.key)}
                                disabled={!can_update}
                                serverLimitKb={server_upload_limit_kb}
                                onChange={(value) => setValue(row.key, value)}
                                onReset={() => reset([row.key])}
                            />
                        ))}
                    </div>
                )}
            </Card>

            {can_update && (
                <div className="sticky bottom-4 z-10 rounded-2xl border border-border bg-card p-4 shadow-lg">
                    <div className="flex flex-wrap items-end gap-4">
                        <div className="min-w-[220px] flex-1">
                            <Field
                                label="Reason for the change (optional)"
                                htmlFor="reason"
                                error={errors.reason}
                                hint="Kept with the change so others know why."
                            >
                                <input
                                    id="reason"
                                    className={inputClass}
                                    value={reason}
                                    maxLength={500}
                                    onChange={(event) => setReason(event.target.value)}
                                />
                            </Field>
                        </div>

                        <div className="flex items-center gap-4 pb-1">
                            {customizedCount > 0 && (
                                <button
                                    type="button"
                                    className={linkButton}
                                    disabled={processing}
                                    onClick={() => setConfirm('reset')}
                                >
                                    Reset page to defaults
                                </button>
                            )}
                            <button
                                type="button"
                                className={primaryButton}
                                disabled={processing || changed.length === 0}
                                onClick={() => (needsConfirm ? setConfirm('save') : save())}
                            >
                                {processing
                                    ? 'Saving...'
                                    : changed.length === 0
                                      ? 'No changes'
                                      : `Save ${changed.length} ${changed.length === 1 ? 'change' : 'changes'}`}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            <ConfirmationModal
                open={confirm === 'save'}
                title="Apply security-relevant changes?"
                description={`This affects everyone immediately: ${changed
                    .filter((row) => row.sensitive)
                    .map((row) => row.label.toLowerCase())
                    .join(', ')}.`}
                confirmLabel="Apply changes"
                onConfirm={save}
                onCancel={() => setConfirm(null)}
            />
            <ConfirmationModal
                open={confirm === 'reset'}
                title={`Reset "${group.label}" to defaults?`}
                description={`${customizedCount} customized ${customizedCount === 1 ? 'value' : 'values'} on this page will go back to the built-in default. Unsaved edits on this page are discarded.`}
                confirmLabel="Reset to defaults"
                onConfirm={() => reset(null)}
                onCancel={() => setConfirm(null)}
            />
        </div>
    );
}

function SettingField({
    row,
    value,
    error,
    disabled,
    serverLimitKb,
    onChange,
    onReset,
}: {
    row: SettingRow;
    value: Value;
    error?: string;
    disabled: boolean;
    serverLimitKb: number;
    onChange: (value: Value) => void;
    onReset: () => void;
}) {
    const id = `setting-${row.key.replace(/[^a-z0-9]/gi, '-')}`;
    const isDirty = !sameValue(value, row.value);
    const atDefault = sameValue(value, row.default);
    const overServerLimit =
        row.unit === 'KB' && row.type === 'integer' && serverLimitKb > 0 && Number(value) > serverLimitKb;

    return (
        <div className="grid gap-3 py-5 first:pt-0 last:pb-0 md:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] md:gap-8">
            <div>
                <div className="flex flex-wrap items-center gap-2">
                    <label htmlFor={row.type === 'multiselect' ? undefined : id} className="text-sm font-semibold text-foreground">
                        {row.label}
                    </label>
                    {row.customized && !isDirty && <Badge tone="indigo">Customized</Badge>}
                    {isDirty && <Badge tone="amber">Unsaved</Badge>}
                    {row.sensitive && <Badge tone="red">Security</Badge>}
                </div>
                {row.description && <p className="mt-1 text-sm text-muted-foreground">{row.description}</p>}
                {row.hint && <p className="mt-1 text-xs text-muted-foreground">{row.hint}</p>}
                <p className="mt-2 text-xs text-muted-foreground">
                    Default: {describe(row, row.default)}
                    {row.customized && row.updated_by && (
                        <>
                            {' · '}Changed by {row.updated_by}
                            {row.updated_at ? `, ${formatWhen(row.updated_at)}` : ''}
                        </>
                    )}
                </p>
            </div>

            <div>
                <Control id={id} row={row} value={value} disabled={disabled} onChange={onChange} />

                {error && (
                    <p role="alert" className="mt-1.5 text-sm text-destructive">
                        {error}
                    </p>
                )}
                {overServerLimit && !error && (
                    <p className="mt-1.5 text-xs text-brand-amber-ink">
                        The server currently accepts uploads up to {Math.floor(serverLimitKb / 1024)} MB (PHP limits), so
                        larger files will still fail until the server limit is raised.
                    </p>
                )}

                {!disabled && row.customized && !isDirty && !atDefault && (
                    <button type="button" className={cn(linkButton, 'mt-2 text-xs')} onClick={onReset}>
                        Reset to default
                    </button>
                )}
            </div>
        </div>
    );
}

function Control({
    id,
    row,
    value,
    disabled,
    onChange,
}: {
    id: string;
    row: SettingRow;
    value: Value;
    disabled: boolean;
    onChange: (value: Value) => void;
}) {
    switch (row.type) {
        case 'boolean':
            return (
                <label className="inline-flex items-center gap-3 text-sm text-foreground">
                    <input
                        id={id}
                        type="checkbox"
                        className="size-5 rounded border-input text-primary focus:ring-ring"
                        checked={value === true}
                        disabled={disabled}
                        onChange={(event) => onChange(event.target.checked)}
                    />
                    {value === true ? 'On' : 'Off'}
                </label>
            );

        case 'integer':
            return (
                <div className="flex items-center gap-2">
                    <input
                        id={id}
                        type="number"
                        inputMode="numeric"
                        className={cn(inputClass, 'max-w-[10rem]')}
                        min={row.min ?? undefined}
                        max={row.max ?? undefined}
                        value={String(value)}
                        disabled={disabled}
                        onChange={(event) => onChange(event.target.value === '' ? '' : Number(event.target.value))}
                    />
                    {row.unit && <span className="text-sm text-muted-foreground">{row.unit}</span>}
                    {row.min !== null && row.max !== null && (
                        <span className="text-xs text-muted-foreground">
                            ({row.min}–{row.max})
                        </span>
                    )}
                </div>
            );

        case 'select':
            return (
                <select
                    id={id}
                    className={inputClass}
                    value={String(value)}
                    disabled={disabled}
                    onChange={(event) => onChange(event.target.value)}
                >
                    {row.options.map((option) => (
                        <option key={String(option.value)} value={String(option.value)}>
                            {option.label}
                        </option>
                    ))}
                </select>
            );

        case 'multiselect': {
            const selected = Array.isArray(value) ? value.map(String) : [];

            return (
                <div id={id} role="group" aria-label={row.label} className="flex flex-wrap gap-2">
                    {row.options.map((option) => {
                        const on = selected.includes(String(option.value));

                        return (
                            <label
                                key={String(option.value)}
                                className={cn(
                                    'inline-flex h-9 cursor-pointer items-center gap-2 rounded-lg border px-3 text-sm transition-colors',
                                    on
                                        ? 'border-primary bg-secondary font-semibold text-primary'
                                        : 'border-input bg-card text-foreground hover:bg-muted',
                                    disabled && 'cursor-not-allowed opacity-60',
                                )}
                            >
                                <input
                                    type="checkbox"
                                    className="sr-only"
                                    checked={on}
                                    disabled={disabled}
                                    onChange={(event) => {
                                        const next = event.target.checked
                                            ? [...selected, String(option.value)]
                                            : selected.filter((item) => item !== String(option.value));

                                        // Keep the option order and original type so equal choices compare equal.
                                        onChange(
                                            row.options
                                                .filter((o) => next.includes(String(o.value)))
                                                .map((o) => o.value),
                                        );
                                    }}
                                />
                                {option.label}
                            </label>
                        );
                    })}
                </div>
            );
        }

        default:
            return (
                <input
                    id={id}
                    type={row.type === 'email' ? 'email' : 'text'}
                    className={inputClass}
                    maxLength={row.max_length ?? undefined}
                    value={String(value)}
                    disabled={disabled}
                    onChange={(event) => onChange(event.target.value)}
                />
            );
    }
}

/** One row per numbered record type, with a live preview of what the next number will look like. */
function NumberingTable({
    settings,
    values,
    errorFor,
    onChange,
    disabled,
}: {
    settings: SettingRow[];
    values: Record<string, Value>;
    errorFor: (key: string) => string | undefined;
    onChange: (key: string, value: Value) => void;
    disabled: boolean;
}) {
    const entities = Array.from(new Set(settings.map((row) => row.key.split('.')[1])));
    const find = (entity: string, field: string) => settings.find((row) => row.key === `numbering.${entity}.${field}`);
    const year = new Date().getFullYear();

    return (
        <div className="space-y-4">
            <p className="rounded-xl bg-muted px-4 py-3 text-sm text-muted-foreground">
                Changing a format only affects numbers issued from now on. Numbers already on records are never
                rewritten, and counters carry on from where they were.
            </p>

            <div className="overflow-x-auto rounded-xl border border-border">
                <table className="min-w-full divide-y divide-border text-sm">
                    <thead className="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th className="px-4 py-3 font-medium">Record</th>
                            <th className="px-4 py-3 font-medium">Prefix</th>
                            <th className="px-4 py-3 font-medium">Digits</th>
                            <th className="px-4 py-3 font-medium">Yearly restart</th>
                            <th className="px-4 py-3 font-medium">Next number looks like</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {entities.map((entity) => {
                            const prefix = find(entity, 'prefix');
                            const padding = find(entity, 'padding');
                            const yearly = find(entity, 'yearly');

                            if (!prefix || !padding || !yearly) {
                                return null;
                            }

                            const rowError = errorFor(prefix.key) ?? errorFor(padding.key) ?? errorFor(yearly.key);
                            const digits = Math.min(Math.max(Number(values[padding.key]) || 4, 1), 12);
                            const sample = `${String(values[prefix.key])}-${values[yearly.key] === true ? `${year}-` : ''}${'1'.padStart(digits, '0')}`;

                            return (
                                <tr key={entity} className="align-top">
                                    <td className="px-4 py-3 font-medium text-foreground">
                                        {prefix.label.replace(/ prefix$/, '')}
                                        {rowError && (
                                            <p role="alert" className="mt-1 max-w-xs text-xs font-normal text-destructive">
                                                {rowError}
                                            </p>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <input
                                            aria-label={prefix.label}
                                            className={cn(inputClass, 'h-10 w-28 uppercase')}
                                            value={String(values[prefix.key])}
                                            maxLength={10}
                                            disabled={disabled}
                                            onChange={(event) => onChange(prefix.key, event.target.value.toUpperCase())}
                                        />
                                    </td>
                                    <td className="px-4 py-3">
                                        <input
                                            aria-label={padding.label}
                                            type="number"
                                            className={cn(inputClass, 'h-10 w-20')}
                                            min={padding.min ?? undefined}
                                            max={padding.max ?? undefined}
                                            value={String(values[padding.key])}
                                            disabled={disabled}
                                            onChange={(event) =>
                                                onChange(padding.key, event.target.value === '' ? '' : Number(event.target.value))
                                            }
                                        />
                                    </td>
                                    <td className="px-4 py-3">
                                        <input
                                            aria-label={yearly.label}
                                            type="checkbox"
                                            className="size-5 rounded border-input text-primary focus:ring-ring"
                                            checked={values[yearly.key] === true}
                                            disabled={disabled}
                                            onChange={(event) => onChange(yearly.key, event.target.checked)}
                                        />
                                    </td>
                                    <td className="px-4 py-3 font-mono text-foreground">{sample}</td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

const statusTone = { ok: 'green', warn: 'amber', fail: 'red', info: 'slate' } as const;
const statusLabel = { ok: 'OK', warn: 'Attention', fail: 'Fix now', info: 'Note' } as const;

function StatusPanel({
    health,
    description,
}: {
    health: NonNullable<Props['health']>;
    description: string;
}) {
    const problems = health.checks.filter((check) => check.status === 'warn' || check.status === 'fail').length;

    return (
        <div className="space-y-5">
            <Card title="System status" description={description}>
                <p
                    role="status"
                    className={cn(
                        'mb-5 rounded-xl px-4 py-3 text-sm font-medium',
                        problems === 0 ? 'bg-secondary text-secondary-foreground' : 'bg-brand-amber-soft text-brand-amber-ink',
                    )}
                >
                    {problems === 0
                        ? 'All checks passed.'
                        : `${problems} ${problems === 1 ? 'item needs' : 'items need'} attention.`}
                </p>

                <ul className="divide-y divide-border">
                    {health.checks.map((check) => (
                        <li key={check.key} className="flex flex-wrap items-start justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-semibold text-foreground">{check.label}</p>
                                <p className="mt-0.5 text-sm text-muted-foreground">{check.detail}</p>
                            </div>
                            <Badge tone={statusTone[check.status]}>{statusLabel[check.status]}</Badge>
                        </li>
                    ))}
                </ul>
            </Card>

            <Card title="Environment">
                <dl className="grid gap-x-8 gap-y-3 text-sm sm:grid-cols-2">
                    {Object.entries(health.environment).map(([label, value]) => (
                        <div key={label} className="flex justify-between gap-4 border-b border-border pb-2">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="font-medium text-foreground">{value}</dd>
                        </div>
                    ))}
                </dl>
            </Card>
        </div>
    );
}
