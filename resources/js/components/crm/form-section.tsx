import type { ReactNode } from 'react';

/** A titled card inside a form, e.g. "Lead details" and "Ownership". */
export default function FormSection({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="rounded-2xl border border-border bg-card p-6">
            <h2 className="mb-4 text-lg font-bold text-foreground">{title}</h2>
            {children}
        </section>
    );
}
