import type { ReactNode } from 'react';

export default function DefinitionList({ items }: { items: { label: string; value: ReactNode }[] }) {
    return (
        <dl className="grid gap-x-6 gap-y-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
            {items.map((item) => (
                <div key={item.label}>
                    <dt className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">{item.label}</dt>
                    <dd className="mt-1 text-[15px] font-semibold text-foreground">{item.value ?? '—'}</dd>
                </div>
            ))}
        </dl>
    );
}
