import { useEffect, useState } from 'react';
import AuditDiff from '@/components/audit/audit-diff';
import { EntryBadges } from '@/components/audit/audit-badges';
import type { AuditEntry } from '@/types/audit';

type Props = { type: string; id: number };

type Timeline = { entries: AuditEntry[]; next_page: number | null; total: number };

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) : 'Unknown date');

/** History of one record grouped by day. Loads when first rendered, so mount it lazily (see AuditHistory). */
export default function AuditTimeline({ type, id }: Props) {
    const [entries, setEntries] = useState<AuditEntry[]>([]);
    const [next, setNext] = useState<number | null>(1);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [open, setOpen] = useState<number | null>(null);

    async function load(page: number) {
        setLoading(true);
        setError(null);

        try {
            const response = await fetch(`/audit-logs/${type}/${id}/timeline?page=${page}`, { headers: { Accept: 'application/json' } });

            if (!response.ok) {
                throw new Error(response.status === 403 ? 'You are not allowed to see the history of this record.' : 'Could not load the history.');
            }

            const data = (await response.json()) as Timeline;
            setEntries((current) => (page === 1 ? data.entries : [...current, ...data.entries]));
            setNext(data.next_page);
        } catch (e) {
            setError((e as Error).message);
            setNext(null);
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => {
        void load(1);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [type, id]);

    const groups = entries.reduce<Record<string, AuditEntry[]>>((acc, entry) => {
        (acc[day(entry.created_at)] ??= []).push(entry);

        return acc;
    }, {});

    return (
        <div className="space-y-4" aria-live="polite">
            {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
            {!loading && !error && entries.length === 0 && <p className="text-sm text-muted-foreground">No history has been recorded for this record yet.</p>}

            {Object.entries(groups).map(([label, items]) => (
                <section key={label}>
                    <h3 className="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">{label}</h3>
                    <ol className="space-y-2">
                        {items.map((entry) => (
                            <li key={entry.id} className="rounded-xl border border-border bg-card p-3">
                                <button type="button" className="flex w-full flex-wrap items-center justify-between gap-2 text-left focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none" aria-expanded={open === entry.id} onClick={() => setOpen(open === entry.id ? null : entry.id)}>
                                    <span>
                                        <span className="font-medium">{entry.label}</span>
                                        <span className="ml-2 text-sm text-muted-foreground">{entry.actor} · {entry.created_at ? new Date(entry.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : ''}</span>
                                    </span>
                                    <EntryBadges entry={entry} />
                                </button>
                                {open === entry.id && (
                                    <div className="mt-3 space-y-2">
                                        {entry.reason && <p className="text-sm"><span className="font-medium">Reason:</span> {entry.reason}</p>}
                                        <AuditDiff entry={entry} />
                                    </div>
                                )}
                            </li>
                        ))}
                    </ol>
                </section>
            ))}

            {loading && <p className="text-sm text-muted-foreground">Loading…</p>}
            {next !== null && !loading && (
                <button type="button" onClick={() => void load(next)} className="text-sm font-semibold text-primary hover:underline">Load older entries</button>
            )}
        </div>
    );
}
