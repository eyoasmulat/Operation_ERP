import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AuditDiff from '@/components/audit/audit-diff';
import { EntryBadges } from '@/components/audit/audit-badges';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/shadcn/dialog';
import type { AuditEntry } from '@/types/audit';

type Props = { entryId: number | null; onClose: () => void };

function Row({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div className="grid grid-cols-3 gap-2 py-1 text-sm">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="col-span-2 break-words">{children}</dd>
        </div>
    );
}

/** Right-hand detail panel for one audit entry. Radix Dialog gives focus trapping, Esc to close and screen-reader labels. */
export default function AuditDrawer({ entryId, onClose }: Props) {
    const [entry, setEntry] = useState<AuditEntry | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        setEntry(null);
        setError(null);

        if (entryId === null) {
            return;
        }

        const controller = new AbortController();

        fetch(`/audit-logs/entries/${entryId}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error(response.status === 404 ? 'This entry is not available to you.' : 'Could not load this entry.'))))
            .then(setEntry)
            .catch((e: Error) => e.name !== 'AbortError' && setError(e.message));

        return () => controller.abort();
    }, [entryId]);

    const query = (key: 'request_id' | 'batch_uuid', value: string) => `/audit-logs?${key}=${encodeURIComponent(value)}`;

    return (
        <Dialog open={entryId !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="top-0 right-0 left-auto h-full max-h-screen w-full max-w-xl translate-x-0 translate-y-0 content-start overflow-y-auto rounded-none rounded-l-2xl sm:max-w-xl">
                <DialogTitle>{entry?.label ?? 'Audit entry'}</DialogTitle>
                <DialogDescription>{entry ? <span className="font-mono text-xs">{entry.action}</span> : 'Loading details…'}</DialogDescription>

                {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
                {!entry && !error && <p className="text-sm text-muted-foreground">Loading…</p>}

                {entry && (
                    <div className="space-y-4">
                        <EntryBadges entry={entry} />
                        <dl className="divide-y divide-border">
                            <Row label="When">{entry.created_at ? new Date(entry.created_at).toLocaleString() : '—'}</Row>
                            <Row label="Who">{entry.actor}</Row>
                            <Row label="Record">
                                {entry.subject.url ? <Link href={entry.subject.url} className="text-primary hover:underline">{entry.subject.type} #{entry.subject.id}</Link> : `${entry.subject.type} #${entry.subject.id ?? '—'}`}
                            </Row>
                            <Row label="Reason">{entry.reason ?? '—'}</Row>
                            <Row label="IP address">{entry.ip_address ?? '—'}</Row>
                            <Row label="Source">{[entry.source, entry.http_method, entry.route_name].filter(Boolean).join(' · ') || '—'}</Row>
                            <Row label="Retention">{entry.retention_class}{entry.legal_hold ? ' · legal hold' : ''}</Row>
                        </dl>

                        <AuditDiff entry={entry} />

                        <div className="flex flex-wrap gap-4 text-sm">
                            {entry.request_id && <Link href={query('request_id', entry.request_id)} className="text-primary hover:underline">All entries in this request</Link>}
                            {entry.batch_uuid && <Link href={query('batch_uuid', entry.batch_uuid)} className="text-primary hover:underline">All entries in this batch</Link>}
                        </div>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
