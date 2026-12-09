import { FormEvent, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, ExternalLink, MessageCircle, RefreshCw, Send, Unlink } from 'lucide-react';
import FlashMessage from '@/components/common/flash-message';
import { Button } from '@/components/shadcn/button';
import { Checkbox } from '@/components/shadcn/checkbox';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';

type EventRow = {
    key: string;
    label: string;
    channels: Record<string, boolean>;
};

type ChannelState = {
    provider_enabled: boolean;
    bot_username?: string | null;
    connected: boolean;
    handle: string | null;
    daily_briefing_enabled: boolean;
};

type PreferencesPageProps = {
    events: EventRow[];
    channels: string[];
    critical_note: string;
    messaging?: {
        send_at: string;
        telegram: ChannelState;
        whatsapp: ChannelState;
    };
};

function readCsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    if (match) {
        return decodeURIComponent(match[1]);
    }
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

export default function NotificationPreferences() {
    const { events, channels, critical_note, messaging } = usePage<PreferencesPageProps>().props;
    const [rows, setRows] = useState(events);
    const { put, processing, transform } = useForm({ preferences: [] as { event_key: string; channel: string; enabled: boolean }[] });

    const [tgLink, setTgLink] = useState<string | null>(null);
    const [tgLoading, setTgLoading] = useState(false);
    const [tgVerifying, setTgVerifying] = useState(false);
    const [busyChannel, setBusyChannel] = useState<string | null>(null);

    const waForm = useForm({
        phone: messaging?.whatsapp.handle ?? '',
        daily_briefing_enabled: messaging?.whatsapp.daily_briefing_enabled ?? true,
    });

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

    async function startTelegramConnect() {
        setTgLoading(true);
        try {
            const res = await fetch('/notifications/messaging/telegram/start', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': readCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (res.ok) {
                const json = (await res.json()) as { deep_link: string | null };
                if (json.deep_link) {
                    setTgLink(json.deep_link);
                    window.open(json.deep_link, '_blank', 'noopener,noreferrer');
                }
            }
        } finally {
            setTgLoading(false);
        }
    }

    function verifyTelegramConnect() {
        setTgVerifying(true);
        router.post('/notifications/messaging/telegram/verify', {}, {
            preserveScroll: true,
            onFinish: () => setTgVerifying(false),
        });
    }

    function toggleBriefing(channel: 'telegram' | 'whatsapp', enabled: boolean) {
        setBusyChannel(channel);
        router.post(`/notifications/messaging/${channel}/toggle-briefing`, { enabled }, {
            preserveScroll: true,
            onFinish: () => setBusyChannel(null),
        });
    }

    function sendTestBriefing(channel: 'telegram' | 'whatsapp') {
        setBusyChannel(channel);
        router.post(`/notifications/messaging/${channel}/test`, {}, {
            preserveScroll: true,
            onFinish: () => setBusyChannel(null),
        });
    }

    function disconnectChannel(channel: 'telegram' | 'whatsapp') {
        setBusyChannel(channel);
        router.delete(`/notifications/messaging/${channel}`, {
            preserveScroll: true,
            onFinish: () => {
                setBusyChannel(null);
                if (channel === 'telegram') {
                    setTgLink(null);
                }
            },
        });
    }

    function submitWhatsApp(e: FormEvent) {
        e.preventDefault();
        waForm.post('/notifications/messaging/whatsapp', { preserveScroll: true });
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

            <FlashMessage />

            {/* Messaging Channels & Daily Good-Morning Briefing */}
            {messaging && (
                <div className="mb-6 rounded-xl border border-slate-200 bg-white p-6 space-y-4">
                    <div>
                        <h2 className="text-base font-semibold text-slate-900">
                            Morning Task Briefing &amp; Messaging Channels
                        </h2>
                        <p className="mt-1 text-sm text-slate-500">
                            Receive a personalized good-morning greeting every day at <strong>{messaging.send_at}</strong> with your overdue &amp; due-today tasks, meetings, and role-appropriate essentials.
                        </p>
                    </div>

                    <div className="grid gap-4 lg:grid-cols-2">
                        {/* Telegram Card */}
                        <div className="rounded-xl border border-slate-200 bg-slate-50/50 p-4 space-y-3">
                            <div className="flex items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <MessageCircle className="size-4 text-sky-600" />
                                    <span className="font-semibold text-slate-900">Telegram</span>
                                </div>
                                {messaging.telegram.connected ? (
                                    <span className="inline-flex items-center gap-1 rounded-full border border-emerald-300 bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-900">
                                        <CheckCircle2 className="size-3" />
                                        Connected ({messaging.telegram.handle})
                                    </span>
                                ) : (
                                    <span className="rounded-full border border-slate-300 bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700">
                                        Not connected
                                    </span>
                                )}
                            </div>

                            {messaging.telegram.connected ? (
                                <div className="space-y-3">
                                    <label className="flex items-center gap-2.5 text-sm text-slate-700">
                                        <Checkbox
                                            checked={messaging.telegram.daily_briefing_enabled}
                                            disabled={busyChannel === 'telegram'}
                                            onCheckedChange={(val) => toggleBriefing('telegram', val === true)}
                                        />
                                        Send daily good-morning briefing at {messaging.send_at}
                                    </label>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={busyChannel === 'telegram' || !messaging.telegram.provider_enabled}
                                            onClick={() => sendTestBriefing('telegram')}
                                        >
                                            <Send className="mr-1.5 size-3.5" />
                                            Send Test Briefing
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={busyChannel === 'telegram'}
                                            onClick={() => disconnectChannel('telegram')}
                                        >
                                            <Unlink className="mr-1.5 size-3.5" />
                                            Disconnect
                                        </Button>
                                    </div>
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    <p className="text-xs text-slate-600">
                                        1-click connect — no manual chat ID lookup required. Click below, tap <strong>Start</strong> in Telegram, and you&apos;re linked.
                                    </p>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            disabled={tgLoading || !messaging.telegram.bot_username}
                                            onClick={startTelegramConnect}
                                        >
                                            <ExternalLink className="mr-1.5 size-3.5" />
                                            {tgLoading ? 'Generating link...' : 'Connect Telegram'}
                                        </Button>
                                        {tgLink && (
                                            <>
                                                <Button type="button" size="sm" variant="outline" asChild>
                                                    <a href={tgLink} target="_blank" rel="noopener noreferrer">
                                                        Open Bot Link
                                                    </a>
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="secondary"
                                                    disabled={tgVerifying}
                                                    onClick={verifyTelegramConnect}
                                                >
                                                    <RefreshCw className="mr-1.5 size-3.5" />
                                                    {tgVerifying ? 'Checking...' : 'Verify Connection'}
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                    {!messaging.telegram.bot_username && (
                                        <p className="text-[11px] text-amber-800">
                                            Set <code>TELEGRAM_BOT_USERNAME</code> &amp; <code>TELEGRAM_BOT_TOKEN</code> in <code>.env</code> to enable 1-click linking.
                                        </p>
                                    )}
                                </div>
                            )}
                        </div>

                        {/* WhatsApp Card */}
                        <div className="rounded-xl border border-slate-200 bg-slate-50/50 p-4 space-y-3">
                            <div className="flex items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <MessageCircle className="size-4 text-emerald-600" />
                                    <span className="font-semibold text-slate-900">WhatsApp Business</span>
                                </div>
                                {!messaging.whatsapp.provider_enabled ? (
                                    <span className="rounded-full border border-amber-300 bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-900">
                                        Pending Meta activation
                                    </span>
                                ) : messaging.whatsapp.connected ? (
                                    <span className="inline-flex items-center gap-1 rounded-full border border-emerald-300 bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-900">
                                        <CheckCircle2 className="size-3" />
                                        Ready ({messaging.whatsapp.handle})
                                    </span>
                                ) : (
                                    <span className="rounded-full border border-slate-300 bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700">
                                        Not linked
                                    </span>
                                )}
                            </div>

                            <form onSubmit={submitWhatsApp} className="space-y-3">
                                <div className="flex gap-2">
                                    <Input
                                        type="tel"
                                        placeholder="+2519XXXXXXXX"
                                        value={waForm.data.phone}
                                        onChange={(e) => waForm.setData('phone', e.target.value)}
                                        className="h-9 bg-white"
                                    />
                                    <Button type="submit" size="sm" disabled={waForm.processing}>
                                        Save
                                    </Button>
                                </div>
                                {waForm.errors.phone && (
                                    <p className="text-xs text-rose-600">{waForm.errors.phone}</p>
                                )}
                                {messaging.whatsapp.connected && (
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <label className="flex items-center gap-2 text-xs text-slate-700">
                                            <Checkbox
                                                checked={messaging.whatsapp.daily_briefing_enabled}
                                                disabled={busyChannel === 'whatsapp'}
                                                onCheckedChange={(val) => toggleBriefing('whatsapp', val === true)}
                                            />
                                            Daily morning briefing enabled
                                        </label>
                                        <div className="flex gap-2">
                                            {messaging.whatsapp.provider_enabled && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={busyChannel === 'whatsapp'}
                                                    onClick={() => sendTestBriefing('whatsapp')}
                                                >
                                                    <Send className="mr-1.5 size-3.5" />
                                                    Test
                                                </Button>
                                            )}
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={busyChannel === 'whatsapp'}
                                                onClick={() => disconnectChannel('whatsapp')}
                                            >
                                                Disconnect
                                            </Button>
                                        </div>
                                    </div>
                                )}
                            </form>
                        </div>
                    </div>
                </div>
            )}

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
