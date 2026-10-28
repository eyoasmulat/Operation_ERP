import type { ReactNode } from 'react';

export function StatCard({ label, value }: { label: string; value: ReactNode }) {
    return (
        <div className="rounded-2xl border border-border bg-card px-5 py-4">
            <p className="text-[28px] leading-tight font-bold tracking-tight text-foreground">{value}</p>
            <p className="mt-0.5 text-sm text-muted-foreground">{label}</p>
        </div>
    );
}

/** Four tiles in a row on wide screens (Open reviews, Waiting for me, ...). */
export function StatGrid({ children }: { children: ReactNode }) {
    return <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{children}</div>;
}
