import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Card, Field, inputClass, primaryButton } from '@/components/access/ui';

type Settings = {
    enabled: boolean;
    send_at: string;
    sections: string[];
    thresholds: {
        cost_center_budget_percent: number;
        escalation_pending_hours: number;
    };
    recipient_role_ids: number[];
    recipient_user_ids: number[];
};

type Props = {
    settings: Settings;
    sections: Record<string, string>;
    roles: { id: number; name: string }[];
    users: { id: number; name: string; email: string }[];
    timezone: string;
    currency: string;
    can_update: boolean;
};

export default function ExecutiveDigestSettings({ settings, sections, roles, users, timezone, currency, can_update }: Props) {
    const form = useForm({
        enabled: settings.enabled,
        send_at: settings.send_at,
        sections: settings.sections,
        cost_center_budget_percent: settings.thresholds.cost_center_budget_percent,
        escalation_pending_hours: settings.thresholds.escalation_pending_hours,
        recipient_role_ids: settings.recipient_role_ids,
        recipient_user_ids: settings.recipient_user_ids,
        reason: '',
    });
    const [testSending, setTestSending] = useState(false);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put('/settings/system/executive-digest', {
            preserveScroll: true,
        });
    }

    function sendTest() {
        setTestSending(true);
        router.post('/settings/system/executive-digest/test', {}, {
            preserveScroll: true,
            onFinish: () => setTestSending(false),
        });
    }

    function toggleId(key: 'recipient_role_ids' | 'recipient_user_ids', id: number, checked: boolean) {
        const selected = form.data[key];
        form.setData(key, checked ? [...selected, id] : selected.filter((item) => item !== id));
    }

    return (
        <AccessShell
            breadcrumbs={[
                { label: 'System', href: '/settings/system' },
                { label: 'Executive digest' },
            ]}
            title="Executive Awareness Digest"
            description="Configure the daily executive summary. The existing Operations Manager project and task overview remains separate."
        >
            <form onSubmit={submit} className="space-y-5">
                {!can_update && (
                    <p className="rounded-xl bg-muted px-4 py-3 text-sm text-muted-foreground">
                        You can view these settings but do not have permission to change them.
                    </p>
                )}
                <Card title="Schedule" description={`Daily report time uses ${timezone}. Finance figures are displayed in ${currency}.`}>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field label="Daily digest" htmlFor="digest-enabled" error={form.errors.enabled}>
                            <label className="flex min-h-10 items-center gap-3 text-sm text-foreground">
                                <input
                                    id="digest-enabled"
                                    type="checkbox"
                                    checked={form.data.enabled}
                                    onChange={(event) => form.setData('enabled', event.target.checked)}
                                    disabled={!can_update}
                                    className="size-4 accent-primary"
                                />
                                Send the digest every day
                            </label>
                        </Field>
                        <Field label="Send time" htmlFor="send-at" error={form.errors.send_at}>
                            <input
                                id="send-at"
                                type="time"
                                value={form.data.send_at}
                                onChange={(event) => form.setData('send_at', event.target.value)}
                                disabled={!can_update}
                                className={inputClass}
                                required
                            />
                        </Field>
                    </div>
                </Card>

                <Card title="Report sections" description="Keep the executive view focused. Each section reports the configured date’s summary and key exceptions.">
                    <div className="grid gap-3 sm:grid-cols-2">
                        {Object.entries(sections).map(([key, label]) => (
                            <label key={key} className="flex items-start gap-3 rounded-xl border border-border p-3 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.sections.includes(key)}
                                    onChange={(event) => form.setData(
                                        'sections',
                                        event.target.checked
                                            ? [...form.data.sections, key]
                                            : form.data.sections.filter((section) => section !== key),
                                    )}
                                    disabled={!can_update}
                                    className="mt-0.5 size-4 accent-primary"
                                />
                                <span className="font-medium">{label}</span>
                            </label>
                        ))}
                    </div>
                    {form.errors.sections && <p role="alert" className="mt-2 text-sm text-destructive">{form.errors.sections}</p>}
                </Card>

                <Card title="Exception thresholds" description="Thresholds are bounded to prevent an accidentally over-broad or empty report.">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field label="Cost center budget threshold (%)" htmlFor="budget-threshold" error={form.errors.cost_center_budget_percent}>
                            <input
                                id="budget-threshold"
                                type="number"
                                min={1}
                                max={100}
                                value={form.data.cost_center_budget_percent}
                                onChange={(event) => form.setData('cost_center_budget_percent', Number(event.target.value))}
                                disabled={!can_update}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Escalation pending threshold (hours)" htmlFor="escalation-threshold" error={form.errors.escalation_pending_hours}>
                            <input
                                id="escalation-threshold"
                                type="number"
                                min={1}
                                max={720}
                                value={form.data.escalation_pending_hours}
                                onChange={(event) => form.setData('escalation_pending_hours', Number(event.target.value))}
                                disabled={!can_update}
                                className={inputClass}
                            />
                        </Field>
                    </div>
                </Card>

                <Card title="Recipients" description="Recipients must have the Executive Digest permission. Newly configured recipients are checked again before each delivery.">
                    <div className="grid gap-6 lg:grid-cols-2">
                        <fieldset className="space-y-2">
                            <legend className="block text-xs font-bold uppercase tracking-wider text-muted-foreground">Eligible roles</legend>
                            <div id="recipient-roles" role="group" aria-label="Eligible roles" className="max-h-64 space-y-2 overflow-y-auto rounded-xl border border-border p-3">
                                {roles.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">No active roles currently have the permission.</p>
                                ) : roles.map((role) => (
                                    <label key={role.id} className="flex items-center gap-3 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={form.data.recipient_role_ids.includes(role.id)}
                                            onChange={(event) => toggleId('recipient_role_ids', role.id, event.target.checked)}
                                            disabled={!can_update}
                                            className="size-4 accent-primary"
                                        />
                                        {role.name}
                                    </label>
                                ))}
                            </div>
                            {form.errors.recipient_role_ids && <p role="alert" className="mt-2 text-sm text-destructive">{form.errors.recipient_role_ids}</p>}
                        </fieldset>
                        <fieldset className="space-y-2">
                            <legend className="block text-xs font-bold uppercase tracking-wider text-muted-foreground">Explicit users</legend>
                            <div id="recipient-users" role="group" aria-label="Explicit users" className="max-h-64 space-y-2 overflow-y-auto rounded-xl border border-border p-3">
                                {users.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">No active users currently have the permission.</p>
                                ) : users.map((user) => (
                                    <label key={user.id} className="flex items-center gap-3 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={form.data.recipient_user_ids.includes(user.id)}
                                            onChange={(event) => toggleId('recipient_user_ids', user.id, event.target.checked)}
                                            disabled={!can_update}
                                            className="size-4 accent-primary"
                                        />
                                        <span>{user.name} <span className="text-muted-foreground">({user.email})</span></span>
                                    </label>
                                ))}
                            </div>
                            {form.errors.recipient_user_ids && <p role="alert" className="mt-2 text-sm text-destructive">{form.errors.recipient_user_ids}</p>}
                        </fieldset>
                    </div>
                </Card>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <button
                        type="button"
                        onClick={sendTest}
                        disabled={!can_update || testSending}
                        className="inline-flex h-10 items-center justify-center rounded-xl border border-primary/30 bg-card px-4 text-sm font-semibold text-primary hover:bg-primary/5 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        {testSending ? 'Queueing test…' : 'Send test digest to me'}
                    </button>
                    <button type="submit" disabled={!can_update || form.processing} className={primaryButton}>
                        {form.processing ? 'Saving…' : 'Save digest settings'}
                    </button>
                </div>
                {form.errors.reason && <p role="alert" className="text-sm text-destructive">{form.errors.reason}</p>}
            </form>
        </AccessShell>
    );
}
