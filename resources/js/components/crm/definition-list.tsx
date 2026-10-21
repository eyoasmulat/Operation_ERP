import type { ReactNode } from 'react';

export default function DefinitionList({ items }: { items: { label: string; value: ReactNode }[] }) {
    return (
        <dl className="grid gap-3 text-sm md:grid-cols-2">
            {items.map((item) => (
                <div key={item.label}>
                    <dt className="text-slate-500">{item.label}</dt>
                    <dd className="text-slate-900">{item.value ?? '—'}</dd>
                </div>
            ))}
        </dl>
    );
}
