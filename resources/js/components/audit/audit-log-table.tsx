import { Link } from '@inertiajs/react';
import { useState } from 'react';
import AuditDiff from '../../components/audit/audit-diff';
import { EntryBadges } from '../../components/audit/audit-badges';
import type { AuditEntry } from '../../types/audit';

export type { AuditEntry };

const when = (iso: string | null): string => (iso ? new Date(iso).toLocaleString() : '—');

/** Newest-first list of already-loaded entries (record history page). Click a row to see what changed. */
export default function AuditLogTable({ entries, showRecordLink = true }: { entries: AuditEntry[]; showRecordLink?: boolean }) {
    const [open, setOpen] = useState<number | null>(null);

    return (
        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-1">
            <div className="overflow-x-auto">
                <table className="min-w-full text-left text-sm">
                    <thead className="border-b-2 border-[#BED6F7] bg-[linear-gradient(180deg,#EDF4FE_0%,#E2EEFD_100%)]">
                        <tr>
                            <th scope="col" className="px-6 py-3.5 text-xs font-bold tracking-wider text-[#0A1F44] uppercase">When</th>
                            <th scope="col" className="px-6 py-3.5 text-xs font-bold tracking-wider text-[#0A1F44] uppercase">Who</th>
                            <th scope="col" className="px-6 py-3.5 text-xs font-bold tracking-wider text-[#0A1F44] uppercase">Action</th>
                            <th scope="col" className="px-6 py-3.5 text-xs font-bold tracking-wider text-[#0A1F44] uppercase">Record</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-[#EEF3FA]">
                        {entries.length === 0 && (
                            <tr>
                                <td colSpan={4} className="px-6 py-10 text-center text-sm font-medium text-muted-foreground">No audit entries match.</td>
                            </tr>
                        )}
                        {entries.map((entry) => (
                            <FragmentRow key={entry.id} entry={entry} open={open === entry.id} onToggle={() => setOpen(open === entry.id ? null : entry.id)} showRecordLink={showRecordLink} />
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

function FragmentRow({ entry, open, onToggle, showRecordLink }: { entry: AuditEntry; open: boolean; onToggle: () => void; showRecordLink: boolean }) {
    return (
        <>
            <tr className="cursor-pointer transition-colors hover:bg-[#F4F8FE]">
                <td className="px-6 py-4 whitespace-nowrap text-muted-foreground">
                    <button type="button" aria-expanded={open} onClick={onToggle} className="text-left font-medium hover:text-primary focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none">{when(entry.created_at)}</button>
                </td>
                <td className="px-6 py-4 font-medium text-foreground">{entry.actor}</td>
                <td className="px-6 py-4"><span className="font-mono text-xs">{entry.action}</span> <EntryBadges entry={entry} /></td>
                <td className="px-6 py-4 text-xs text-muted-foreground">{entry.subject.type} #{entry.subject.id ?? '—'}</td>
            </tr>
            {open && (
                <tr className="bg-(--ait-card-header-well)">
                    <td colSpan={4} className="space-y-3 px-6 py-5 text-sm">
                        <p className="text-xs text-muted-foreground">IP {entry.ip_address ?? 'not available'} · {entry.reason ? `Reason: ${entry.reason}` : 'No reason recorded'}</p>
                        <AuditDiff entry={entry} />
                        {showRecordLink && entry.subject.url && (
                            <Link href={entry.subject.url} className="text-xs font-semibold text-primary hover:underline">View full history of this record</Link>
                        )}
                    </td>
                </tr>
            )}
        </>
    );
}
