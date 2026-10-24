import { FormEvent, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Button } from '@/components/shadcn/button';
import { Checkbox } from '@/components/shadcn/checkbox';
import { Label } from '@/components/shadcn/label';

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
        <>
            <Head title="Company notification settings" />

            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900">Company notifications</h1>
                    <p className="mt-1 max-w-2xl text-sm text-slate-500">
                        Turn event types on or off for everyone, and choose which roles receive each alert.
                        Critical events stay on.
                    </p>
                </div>
                <Button variant="outline" asChild>
                    <Link href="/notifications">Back to inbox</Link>
                </Button>
            </div>

            <form onSubmit={submit} className="space-y-4">
                {events.map((row) => (
                    <div key={row.key} className="rounded-xl border border-slate-200 bg-white p-5">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p className="font-medium text-slate-900">{row.label}</p>
                                <p className="mt-0.5 text-xs text-slate-400">{row.key}</p>
                            </div>
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id={`enabled-${row.key}`}
                                    checked={row.enabled}
                                    disabled={row.critical}
                                    onCheckedChange={(value) => setEnabled(row.key, value === true)}
                                />
                                <Label htmlFor={`enabled-${row.key}`} className="text-sm">
                                    {row.critical ? 'Always on (critical)' : 'Enabled'}
                                </Label>
                            </div>
                        </div>

                        {row.available_recipients.length > 0 ? (
                            <div className="mt-4 flex flex-wrap gap-4">
                                {row.available_recipients.map((role) => (
                                    <div key={role} className="flex items-center gap-2">
                                        <Checkbox
                                            id={`${row.key}-${role}`}
                                            checked={row.recipients.includes(role)}
                                            onCheckedChange={(value) => toggleRecipient(row.key, role, value === true)}
                                        />
                                        <Label htmlFor={`${row.key}-${role}`} className="text-sm text-slate-700">
                                            {recipient_labels[role] ?? role}
                                        </Label>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="mt-3 text-xs text-slate-500">Recipients are fixed by escalation rules.</p>
                        )}
                    </div>
                ))}

                <Button type="submit" disabled={processing}>
                    Save company settings
                </Button>
            </form>
        </>
    );
}
