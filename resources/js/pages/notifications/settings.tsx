import { FormEvent, useState } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import ModuleSubnav from '../../components/common/module-subnav';
import { Button } from '../../components/shadcn/button';
import { Checkbox } from '../../components/shadcn/checkbox';
import { Label } from '../../components/shadcn/label';

type EventRow = {
    key: string;
    label: string;
    critical: boolean;
    enabled: boolean;
    recipients: string[];
    available_recipients: string[];
};

type SettingsPageProps = {
    events: EventRow[];
    recipient_labels: Record<string, string>;
};

export default function NotificationSettings() {
    const { events: initial, recipient_labels } = usePage<SettingsPageProps>().props;
    const [events, setEvents] = useState(initial);
    const { put, processing, transform } = useForm({ events: [] as { event_key: string; enabled: boolean; recipients: string[] }[] });

    function setEnabled(key: string, enabled: boolean) {
        setEvents((rows) =>
            rows.map((row) => (row.key === key && !row.critical ? { ...row, enabled } : row)),
        );
    }

    function toggleRecipient(key: string, role: string, on: boolean) {
        setEvents((rows) =>
            rows.map((row) => {
                if (row.key !== key) {
                    return row;
                }

                const recipients = on
                    ? Array.from(new Set([...row.recipients, role]))
                    : row.recipients.filter((r) => r !== role);

                return { ...row, recipients };
            }),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        transform(() => ({
            events: events.map((row) => ({
                event_key: row.key,
                enabled: row.enabled,
                recipients: row.recipients,
            })),
        }));
        put('/notifications/settings', { preserveScroll: true });
    }

    return (
        <AccessShell
            subnav={false}
            breadcrumbs={[
                { label: 'System', href: '/settings/system' },
                { label: 'Notification rules' },
            ]}
            title="Company notifications"
            description="Turn event types on or off for everyone, and choose which roles receive each alert. Critical events stay on."
            actions={
                <Button variant="outline" asChild>
                    <Link href="/notifications">Back to inbox</Link>
                </Button>
            }
        >
            <ModuleSubnav module="system" className="lg:hidden" />
            <form onSubmit={submit} className="space-y-4">
                {events.map((row) => (
                    <div key={row.key} className="rounded-2xl border border-border bg-card p-5 shadow-xs">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p className="font-semibold text-foreground">{row.label}</p>
                                <p className="mt-0.5 text-xs text-muted-foreground">{row.key}</p>
                            </div>
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id={`enabled-${row.key}`}
                                    checked={row.enabled}
                                    disabled={row.critical}
                                    onCheckedChange={(value) => setEnabled(row.key, value === true)}
                                />
                                <Label htmlFor={`enabled-${row.key}`} className="text-sm font-medium text-foreground">
                                    {row.critical ? 'Always on (critical)' : 'Enabled'}
                                </Label>
                            </div>
                        </div>

                        {row.available_recipients.length > 0 ? (
                            <div className="mt-4 flex flex-wrap gap-4 border-t border-border/60 pt-3">
                                {row.available_recipients.map((role) => (
                                    <div key={role} className="flex items-center gap-2">
                                        <Checkbox
                                            id={`${row.key}-${role}`}
                                            checked={row.recipients.includes(role)}
                                            onCheckedChange={(value) => toggleRecipient(row.key, role, value === true)}
                                        />
                                        <Label htmlFor={`${row.key}-${role}`} className="text-sm text-foreground">
                                            {recipient_labels[role] ?? role}
                                        </Label>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="mt-3 text-xs text-muted-foreground">Recipients are fixed by escalation rules.</p>
                        )}
                    </div>
                ))}

                <Button
                    type="submit"
                    disabled={processing}
                    className="rounded-[10px] bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] text-white shadow-glow hover:opacity-95"
                >
                    Save company settings
                </Button>
            </form>
        </AccessShell>
    );
}
