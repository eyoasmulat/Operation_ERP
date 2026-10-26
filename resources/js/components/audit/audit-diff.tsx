import type { AuditEntry } from '@/types/audit';

const REDACTED = '[REDACTED]';
const DATE_LIKE = /^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?)?/;

/** "date_of_birth" -> "Date of birth" */
export function fieldLabel(field: string): string {
    const text = field.replace(/_id$/, '').replace(/[_.]+/g, ' ').trim();

    return text.charAt(0).toUpperCase() + text.slice(1);
}

function Value({ value }: { value: unknown }) {
    if (value === REDACTED) {
        return <span className="inline-flex h-5 items-center rounded-full bg-muted px-2 text-xs font-semibold text-muted-foreground">redacted</span>;
    }

    if (value === undefined || value === null || value === '') {
        return <span className="text-muted-foreground">—</span>;
    }

    if (typeof value === 'boolean') {
        return <span>{value ? 'Yes' : 'No'}</span>;
    }

    if (typeof value === 'string' && DATE_LIKE.test(value) && !Number.isNaN(Date.parse(value))) {
        return <span>{value.length <= 10 ? new Date(`${value}T00:00:00`).toLocaleDateString() : new Date(value).toLocaleString()}</span>;
    }

    if (typeof value === 'string') {
        // Enum-like values (snake_case words) read better humanised.
        return <span className="break-words">{/^[a-z]+(_[a-z]+)+$/.test(value) ? fieldLabel(value) : value}</span>;
    }

    if (typeof value === 'object') {
        return (
            <details>
                <summary className="cursor-pointer text-xs text-muted-foreground">View data</summary>
                <pre className="mt-1 max-h-48 overflow-auto rounded bg-muted p-2 text-xs">{JSON.stringify(value, null, 2)}</pre>
            </details>
        );
    }

    return <span>{String(value)}</span>;
}

/** Field-by-field old -> new view of one audit entry, with a "changed N fields" summary. */
export default function AuditDiff({ entry }: { entry: AuditEntry }) {
    const fields = Array.from(new Set([...Object.keys(entry.old ?? {}), ...Object.keys(entry.new ?? {})]));

    if (fields.length === 0) {
        return <p className="text-sm text-muted-foreground">No field values were recorded for this action.</p>;
    }

    return (
        <div className="space-y-2">
            <p className="text-xs font-semibold text-muted-foreground">
                {entry.masked ? 'Values hidden: you do not have access to sensitive entries.' : `Changed ${fields.length} ${fields.length === 1 ? 'field' : 'fields'}`}
            </p>
            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <caption className="sr-only">Changed fields</caption>
                    <thead className="text-xs text-muted-foreground">
                        <tr>
                            <th scope="col" className="py-1 pr-4 font-medium">Field</th>
                            <th scope="col" className="py-1 pr-4 font-medium">Before</th>
                            <th scope="col" className="py-1 font-medium">After</th>
                        </tr>
                    </thead>
                    <tbody>
                        {fields.map((field) => (
                            <tr key={field} className="border-t border-border align-top">
                                <th scope="row" className="py-1.5 pr-4 font-medium">{fieldLabel(field)}</th>
                                <td className="py-1.5 pr-4 text-red-700"><Value value={entry.old?.[field]} /></td>
                                <td className="py-1.5 text-emerald-700"><Value value={entry.new?.[field]} /></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {entry.properties && (
                <details>
                    <summary className="cursor-pointer text-xs font-semibold text-muted-foreground">Properties</summary>
                    <pre className="mt-1 max-h-60 overflow-auto rounded bg-muted p-2 text-xs">{JSON.stringify(entry.properties, null, 2)}</pre>
                </details>
            )}
        </div>
    );
}
