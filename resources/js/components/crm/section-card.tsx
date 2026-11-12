import type { ComponentType, ReactNode } from 'react';
import { Badge } from '../../components/shadcn/badge';
import { cn } from '../../lib/utils';

type Props = {
    title: string;
    subtitle?: string;
    badge?: ReactNode;
    icon?: ComponentType<{ className?: string }>;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
    noTopAccent?: boolean;
};

export default function SectionCard({
    title,
    subtitle,
    badge,
    icon: Icon,
    actions,
    children,
    className,
    noTopAccent = false,
}: Props) {
    return (
        <section
            className={cn(
                'relative overflow-hidden rounded-2xl border border-border bg-card p-5 shadow-xs transition-shadow duration-200 lg:p-6',
                className,
            )}
        >
            {!noTopAccent && (
                <span
                    className="absolute inset-x-0 top-0 h-1 bg-linear-to-r from-[#0057C6] to-[#4DA3FF]"
                    aria-hidden="true"
                />
            )}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    {Icon && (
                        <div className="flex size-9 items-center justify-center rounded-xl bg-linear-to-br from-[#0057C6] to-[#4DA3FF] text-white shadow-2xs">
                            <Icon className="size-4.5" />
                        </div>
                    )}
                    <div>
                        <h2 className="text-base font-bold leading-tight text-foreground">{title}</h2>
                        {subtitle && <p className="mt-0.5 text-xs text-muted-foreground">{subtitle}</p>}
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {badge && typeof badge === 'string' ? (
                        <Badge variant="outline" className="border-primary/25 bg-primary/5 px-2.5 py-0.5 text-xs font-semibold text-primary">
                            {badge}
                        </Badge>
                    ) : (
                        badge
                    )}
                    {actions}
                </div>
            </div>
            <div className="mt-5">{children}</div>
        </section>
    );
}
