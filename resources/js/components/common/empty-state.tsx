import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Inbox } from 'lucide-react';
import ButtonLink from '../../components/ui/button-link';

type Props = {
    icon?: LucideIcon;
    title: string;
    description?: string;
    actionLabel?: string;
    actionHref?: string;
    children?: ReactNode;
    className?: string;
};

export default function EmptyState({
    icon: Icon = Inbox,
    title,
    description,
    actionLabel,
    actionHref,
    children,
    className = '',
}: Props) {
    return (
        <div className={`flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-card/60 px-6 py-12 text-center ${className}`}>
            <div className="flex size-14 items-center justify-center rounded-2xl bg-secondary text-primary shadow-xs">
                <Icon className="size-7" strokeWidth={1.8} aria-hidden />
            </div>
            <h3 className="mt-4 text-base font-bold tracking-tight text-foreground">{title}</h3>
            {description && <p className="mt-1.5 max-w-sm text-sm text-muted-foreground">{description}</p>}
            {actionLabel && actionHref && (
                <div className="mt-5">
                    <ButtonLink href={actionHref} variant="primary">
                        {actionLabel}
                    </ButtonLink>
                </div>
            )}
            {children && <div className="mt-4">{children}</div>}
        </div>
    );
}

export function TableSkeletonRows({ rows = 5, cols = 4 }: { rows?: number; cols?: number }) {
    return (
        <tbody className="divide-y divide-border/60">
            {Array.from({ length: rows }).map((_, r) => (
                <tr key={r} className="animate-pulse">
                    {Array.from({ length: cols }).map((_, c) => (
                        <td key={c} className="px-6 py-4">
                            <div className="h-4 w-full max-w-[120px] rounded-md bg-muted/80" />
                        </td>
                    ))}
                </tr>
            ))}
        </tbody>
    );
}
