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
                'no-scrollbar mb-6 flex items-center gap-1 overflow-x-auto border-b border-[#E3E9F3] pb-px text-sm font-medium',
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
                            '-mb-px inline-flex items-center border-b-2 px-3.5 py-2.5 whitespace-nowrap transition-colors',
                            active
                                ? 'border-[#0057C6] font-semibold text-[#0057C6]'
                                : 'border-transparent text-[#5B6B86] hover:border-[#D5DEEC] hover:text-[#0A1F44]'
                        )}
                    >
                        {item.label}
                    </Link>
                );
            })}
        </nav>
    );
}
