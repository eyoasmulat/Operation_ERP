import type { ReactNode } from 'react';

export default function SectionCard({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) {
    return (
        <section className="rounded-2xl border border-border bg-card p-6">
            <div className="mb-4 flex items-center justify-between gap-3">
                <h2 className="text-lg font-bold text-foreground">{title}</h2>
                {actions}
            </div>
            {children}
        </section>
    );
}
