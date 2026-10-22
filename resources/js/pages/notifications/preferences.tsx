import { FormEvent, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Button } from '@/components/shadcn/button';
import { Checkbox } from '@/components/shadcn/checkbox';
import { Label } from '@/components/shadcn/label';

type EventRow = {
    key: string;
    label: string;
    channels: Record<string, boolean>;
};

type PreferencesPageProps = {
    events: EventRow[];
    channels: string[];
    critical_note: string;
};

export default function NotificationPreferences() {
    const { events, channels, critical_note } = usePage<PreferencesPageProps>().props;
    const [rows, setRows] = useState(events);
    const { put, processing, transform } = useForm({ preferences: [] as { event_key: string; channel: string; enabled: boolean }[] });

    function toggle(eventKey: string, channel: string, enabled: boolean) {
        setRows((current) =>
            current.map((row) =>
                row.key === eventKey
                    ? { ...row, channels: { ...row.channels, [channel]: enabled } }
                    : row,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        const preferences = rows.flatMap((row) =>
            channels.map((channel) => ({
                event_key: row.key,
                channel,
                enabled: Boolean(row.channels[channel]),
            })),
        );

        transform(() => ({ preferences }));
        put('/notifications/preferences', { preserveScroll: true });
    }

    return (
        <>
            <Head title="Notification preferences" />

            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900">Notification preferences</h1>
                    <p className="mt-1 max-w-2xl text-sm text-slate-500">{critical_note}</p>
                </div>
                <Button variant="outline" asChild>
                    <Link href="/notifications">Back to inbox</Link>
                </Button>
            </div>

            <form onSubmit={submit} className="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[28rem] text-left text-sm">
                        <thead>
                            <tr className="border-b border-slate-200 text-slate-500">
                                <th className="py-2 pr-4 font-medium">Event</th>
                                {channels.map((channel) => (
                                    <th key={channel} className="px-3 py-2 font-medium capitalize">
                                        {channel === 'database' ? 'In-app' : channel}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <tr key={row.key} className="border-b border-slate-100">
                                    <td className="py-3 pr-4 text-slate-800">{row.label}</td>
                                    {channels.map((channel) => (
                                        <td key={channel} className="px-3 py-3">
                                            <div className="flex items-center gap-2">
                                                <Checkbox
                                                    id={`${row.key}-${channel}`}
                                                    checked={Boolean(row.channels[channel])}
                                                    onCheckedChange={(value) => toggle(row.key, channel, value === true)}
                                                />
                                                <Label htmlFor={`${row.key}-${channel}`} className="sr-only">
                                                    {row.label} {channel}
                                                </Label>
                                            </div>
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <Button type="submit" disabled={processing}>
                    Save preferences
                </Button>
            </form>
        </>
    );
}
