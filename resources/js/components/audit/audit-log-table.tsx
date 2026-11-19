import { Link } from '@inertiajs/react';
import { ChevronDown, ChevronUp } from 'lucide-react';
import { useState } from 'react';
import AuditDiff from '../../components/audit/audit-diff';
import { EntryBadges } from '../../components/audit/audit-badges';
import { formatActionName, formatSubject } from '../../components/audit/audit-format';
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
                            <th scope="col" className="px-6 py-3.5 text-right text-xs font-bold tracking-wider text-[#0A1F44] uppercase">Changes</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-[#EEF3FA]">
                        {entries.length === 0 && (
                            <tr>
                                <td colSpan={5} className="px-6 py-10 text-center text-sm font-medium text-muted-foreground">No audit entries match.</td>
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
    const title = entry.label ?? formatActionName(entry.action);

    return (
        <>
            <tr onClick={onToggle} className="cursor-pointer transition-colors hover:bg-[#F4F8FE]">
                <td className="px-6 py-4 whitespace-nowrap text-muted-foreground">{when(entry.created_at)}</td>
                <td className="px-6 py-4 font-medium text-foreground">{entry.actor}</td>
                <td className="px-6 py-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-medium text-foreground">{title}</span>
                        <EntryBadges entry={entry} />
                    </div>
                    {entry.action && <div className="mt-0.5 font-mono text-xs text-muted-foreground">{entry.action}</div>}
                </td>
                <td className="px-6 py-4 text-xs text-muted-foreground">{formatSubject(entry.subject)}</td>
                <td className="px-6 py-4 text-right whitespace-nowrap">
                    <button
                        type="button"
                        aria-expanded={open}
                        onClick={(event) => {
                            event.stopPropagation();
                            onToggle();
                        }}
                        className="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold text-primary hover:bg-secondary focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none"
                    >
                        {open ? 'Hide' : 'Details'}
                        {open ? <ChevronUp className="size-3.5" /> : <ChevronDown className="size-3.5" />}
                    </button>
                </td>
            </tr>
            {open && (
                <tr className="bg-(--ait-card-header-well)">
                    <td colSpan={5} className="space-y-3 px-6 py-5 text-sm">
                        <p className="text-xs text-muted-foreground">IP address: {entry.ip_address ?? 'not available'} · {entry.reason ? `Reason: ${entry.reason}` : 'No reason recorded'}</p>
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
