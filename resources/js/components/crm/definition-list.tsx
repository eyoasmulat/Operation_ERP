import type { ReactNode } from 'react';
import { cn } from '../../lib/utils';

export type DefinitionItem = {
    label: string;
    value: ReactNode;
    className?: string;
};

export default function DefinitionList({
    items,
    columns = 3,
    className,
}: {
    items: DefinitionItem[];
    columns?: 2 | 3 | 4;
    className?: string;
}) {
    const colClass =
        columns === 2
            ? 'sm:grid-cols-2'
            : columns === 4
            ? 'sm:grid-cols-2 lg:grid-cols-4'
            : 'sm:grid-cols-2 lg:grid-cols-3';

    return (
        <dl className={cn('grid gap-x-6 gap-y-4 text-sm', colClass, className)}>
            {items.map((item, index) => (
                <div key={`${item.label}-${index}`} className={cn('min-w-0 py-0.5', item.className)}>
                    <dt className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">
                        {item.label}
                    </dt>
                    <dd className="mt-1 text-sm font-semibold text-foreground break-words">
                        {item.value ?? <span className="font-normal text-muted-foreground/60">—</span>}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
