import { Link } from '@inertiajs/react';
import { useState } from 'react';
import AuditDiff from '@/components/audit/audit-diff';
import { EntryBadges } from '@/components/audit/audit-badges';
import type { AuditEntry } from '@/types/audit';

export type { AuditEntry };

const when = (iso: string | null): string => (iso ? new Date(iso).toLocaleString() : '—');

/** Newest-first list of already-loaded entries (record history page). Click a row to see what changed. */
export default function AuditLogTable({ entries, showRecordLink = true }: { entries: AuditEntry[]; showRecordLink?: boolean }) {
    const [open, setOpen] = useState<number | null>(null);

    return (
        <section className="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
            <table className="min-w-full divide-y divide-slate-200 text-sm">
                <thead className="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th scope="col" className="px-4 py-3 font-medium">When</th>
                        <th scope="col" className="px-4 py-3 font-medium">Who</th>
                        <th scope="col" className="px-4 py-3 font-medium">Action</th>
                        <th scope="col" className="px-4 py-3 font-medium">Record</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {entries.length === 0 && (
                        <tr>
                            <td colSpan={4} className="px-4 py-6 text-slate-500">No audit entries match.</td>
                        </tr>
                    )}
                    {entries.map((entry) => (
                        <FragmentRow key={entry.id} entry={entry} open={open === entry.id} onToggle={() => setOpen(open === entry.id ? null : entry.id)} showRecordLink={showRecordLink} />
                    ))}
                </tbody>
            </table>
        </section>
    );
}

function FragmentRow({ entry, open, onToggle, showRecordLink }: { entry: AuditEntry; open: boolean; onToggle: () => void; showRecordLink: boolean }) {
    return (
        <>
            <tr className="cursor-pointer hover:bg-slate-50">
                <td className="px-4 py-3 whitespace-nowrap text-slate-600">
                    <button type="button" aria-expanded={open} onClick={onToggle} className="text-left focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none">{when(entry.created_at)}</button>
                </td>
                <td className="px-4 py-3">{entry.actor}</td>
                <td className="px-4 py-3"><span className="font-mono text-xs">{entry.action}</span> <EntryBadges entry={entry} /></td>
                <td className="px-4 py-3 text-xs text-slate-600">{entry.subject.type} #{entry.subject.id ?? '—'}</td>
            </tr>
            {open && (
                <tr className="bg-slate-50">
                    <td colSpan={4} className="space-y-3 px-4 py-4 text-sm">
                        <p className="text-xs text-slate-600">IP {entry.ip_address ?? 'not available'} · {entry.reason ? `Reason: ${entry.reason}` : 'No reason recorded'}</p>
                        <AuditDiff entry={entry} />
                        {showRecordLink && entry.subject.url && (
                            <Link href={entry.subject.url} className="text-xs font-medium text-sky-700 hover:underline">View full history of this record</Link>
                        )}
                    </td>
                </tr>
            )}
        </>
    );
}
