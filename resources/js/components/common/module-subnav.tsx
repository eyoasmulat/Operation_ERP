import { Link, usePage } from '@inertiajs/react';
import { cn } from '../../lib/utils';

export type SubnavItem = {
    label: string;
    href: string;
    exact?: boolean;
};

type Props = {
    items: SubnavItem[];
    className?: string;
};

export default function ModuleSubnav({ items, className }: Props) {
    const { url } = usePage();
    const currentPath = url.split('?')[0];

    return (
        <nav
            aria-label="Module sub-navigation"
            className={cn(
                'no-scrollbar mb-6 inline-flex max-w-full flex-wrap items-center gap-1.5 overflow-x-auto rounded-xl border border-border bg-card p-1 shadow-2xs',
                className
            )}
        >
            {items.map((item) => {
                const active = item.exact
                    ? currentPath === item.href
                    : currentPath === item.href || currentPath.startsWith(item.href + '/');

                return (
                    <Link
                        key={item.href}
                        href={item.href}
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            'flex items-center gap-2 rounded-[10px] px-3.5 py-1.5 text-sm whitespace-nowrap transition-all duration-150',
                            active
                                ? 'border border-[#BED6F7] bg-(--ait-card-header-well) font-bold text-primary shadow-xs'
                                : 'border border-transparent font-medium text-[#4A607F] hover:bg-[#EEF4FB] hover:text-foreground'
                        )}
                    >
                        {active && <span className="size-1.5 rounded-full bg-primary" aria-hidden />}
                        {item.label}
                    </Link>
                );
            })}
        </nav>
    );
}
