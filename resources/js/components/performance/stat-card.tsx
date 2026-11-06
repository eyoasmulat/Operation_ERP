import type { ReactNode } from 'react';

export function StatCard({ label, value }: { label: string; value: ReactNode }) {
    return (
        <div className="relative overflow-hidden rounded-2xl border border-border bg-card p-5 shadow-card transition-all hover:shadow-2">
            <span className="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#0057C6] to-[#38BDF8]" aria-hidden="true" />
            <p className="text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">{label}</p>
            <p className="mt-2 text-[30px] font-black tracking-tight text-foreground leading-none">{value}</p>
        </div>
    );
}

/** Four tiles in a row on wide screens (Open reviews, Waiting for me, ...). */
export function StatGrid({ children }: { children: ReactNode }) {
    return <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{children}</div>;
}
