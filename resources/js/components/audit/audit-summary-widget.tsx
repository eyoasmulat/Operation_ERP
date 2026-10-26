import { Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { AuditEntry } from '@/types/audit';

type Summary = {
    critical: AuditEntry[];
    failed_logins_24h: number;
    seal: { last_sealed_day: string | null; last_check: 'ok' | 'failed' | 'never'; last_check_at: string | null } | null;
};

/** Dashboard card: recent critical audit events, failed sign-ins in 24 h and the last integrity check. */
export default function AuditSummaryWidget() {
    const { auth } = usePage<{ auth: { permissions?: string[] } }>().props;
    const allowed = (auth.permissions ?? []).includes('audit_logs.view_sensitive');
    const [summary, setSummary] = useState<Summary | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!allowed) {
            return;
        }

        fetch('/audit-logs/summary', { headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : Promise.reject()))
            .then(setSummary)
            .catch(() => setFailed(true));
    }, [allowed]);

    if (!allowed) {
        return null;
    }

    return (
        <section className="rounded-2xl border border-border bg-card p-4" aria-label="Audit summary">
            <div className="mb-3 flex items-center justify-between">
                <h2 className="text-sm font-semibold">Audit</h2>
                <Link href="/audit-logs" className="text-xs font-semibold text-primary hover:underline">Open audit log</Link>
            </div>
            {failed && <p className="text-sm text-red-700">Could not load the audit summary.</p>}
            {!summary && !failed && <p className="text-sm text-muted-foreground">Loading…</p>}
            {summary && (
                <div className="space-y-3 text-sm">
                    <p><span className="text-2xl font-bold">{summary.failed_logins_24h}</span> failed sign-ins in the last 24 hours</p>
                    {summary.seal && (
                        <p className={summary.seal.last_check === 'failed' ? 'font-semibold text-red-700' : 'text-muted-foreground'}>
                            Integrity check: {summary.seal.last_check}{summary.seal.last_sealed_day ? ` · sealed through ${summary.seal.last_sealed_day}` : ''}
                        </p>
                    )}
                    {summary.critical.length === 0 ? (
                        <p className="text-muted-foreground">No critical events.</p>
                    ) : (
                        <ul className="space-y-1">
                            {summary.critical.map((entry) => (
                                <li key={entry.id}><span className="font-medium">{entry.label}</span> <span className="text-muted-foreground">· {entry.created_at ? new Date(entry.created_at).toLocaleString() : ''}</span></li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </section>
    );
}
