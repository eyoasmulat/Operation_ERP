import { ReactNode } from 'react';

export const inputClass =
    'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20 disabled:bg-slate-100 disabled:text-slate-500';

export const primaryButton =
    'rounded-lg bg-brand-teal px-4 py-2 text-sm font-medium text-white hover:bg-brand-teal-hover disabled:cursor-not-allowed disabled:opacity-60';

export const linkButton = 'text-sm font-medium text-brand-teal hover:text-brand-teal-hover disabled:opacity-60';

export const dangerButton = 'text-sm font-medium text-red-600 hover:text-red-800 disabled:opacity-60';

const badgeStyles = {
    green: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    amber: 'bg-amber-50 text-amber-700 ring-amber-200',
    red: 'bg-red-50 text-red-700 ring-red-200',
    slate: 'bg-slate-100 text-slate-600 ring-slate-200',
    indigo: 'bg-indigo-50 text-indigo-700 ring-indigo-200',
} as const;

export function Badge({ tone = 'slate', children }: { tone?: keyof typeof badgeStyles; children: ReactNode }) {
    return <span className={`rounded-full px-2 py-0.5 text-xs font-medium ring-1 ${badgeStyles[tone]}`}>{children}</span>;
}

export function Card({ title, description, children }: { title?: string; description?: string; children: ReactNode }) {
    return (
        <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            {title && <h2 className="text-base font-semibold text-slate-900">{title}</h2>}
            {description && <p className="mt-1 text-sm text-slate-600">{description}</p>}
            <div className={title ? 'mt-4' : ''}>{children}</div>
        </section>
    );
}

export function Field({ label, htmlFor, error, hint, children }: { label: string; htmlFor: string; error?: string; hint?: string; children: ReactNode }) {
    return (
        <div>
            <label htmlFor={htmlFor} className="mb-1 block text-sm font-medium text-slate-700">
                {label}
            </label>
            {children}
            {hint && !error && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
            {error && (
                <p role="alert" className="mt-1 text-sm text-red-600">
                    {error}
                </p>
            )}
        </div>
    );
}

export function Table({ children }: { children: ReactNode }) {
    return (
        <div className="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
            <table className="min-w-full divide-y divide-slate-200 text-sm">{children}</table>
        </div>
    );
}

export function statusTone(status: string): keyof typeof badgeStyles {
    switch (status) {
        case 'active':
            return 'green';
        case 'scheduled':
        case 'pending':
            return 'amber';
        default:
            return 'slate';
    }
}

/** datetime-local value (browser time) -> ISO-8601 UTC for the server; empty stays empty. */
export function toIsoUtc(value: string): string {
    return value === '' ? '' : new Date(value).toISOString();
}

export function formatDateTime(value: string | null): string {
    return value === null ? 'No expiry' : new Date(value).toLocaleString();
}
