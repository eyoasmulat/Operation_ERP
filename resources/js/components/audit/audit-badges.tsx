import { Badge } from '@/components/shadcn/badge';
import type { AuditEntry } from '@/types/audit';
import { formatOutcome, titleCase } from './audit-format';

const SEVERITY_CLASS: Record<string, string> = {
    info: '',
    notice: '',
    warning: 'bg-brand-amber-soft text-brand-amber-ink',
    critical: 'bg-red-50 text-red-700',
};

export function SeverityBadge({ severity }: { severity: string }) {
    return (
        <Badge variant={severity === 'info' ? 'muted' : 'default'} className={SEVERITY_CLASS[severity]}>
            {titleCase(severity)}
        </Badge>
    );
}

export function EntryBadges({ entry }: { entry: Pick<AuditEntry, 'severity' | 'outcome' | 'is_sensitive'> }) {
    return (
        <span className="inline-flex flex-wrap items-center gap-1.5">
            <SeverityBadge severity={entry.severity} />
            {entry.outcome !== 'success' && (<Badge className="bg-red-50 text-red-700">{formatOutcome(entry.outcome)}</Badge>)}
            {entry.is_sensitive && <Badge variant="accent">Sensitive</Badge>}
        </span>
    );
}
