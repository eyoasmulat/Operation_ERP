import { Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { navigation, type NavItem } from '../../lib/navigation';

const isActive = (path: string, href?: string) =>
    href !== undefined && (path === href || path.startsWith(`${href}/`));

function Chevron({ open }: { open: boolean }) {
    return (
        <svg
            className={`h-4 w-4 shrink-0 transition-transform duration-150 ${open ? 'rotate-180' : ''}`}
            viewBox="0 0 20 20"
            fill="currentColor"
            aria-hidden="true"
        >
            <path
                fillRule="evenodd"
                d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z"
                clipRule="evenodd"
            />
        </svg>
    );
}

function DisabledItem({ item }: { item: NavItem }) {
    return (
        <span className="flex cursor-not-allowed items-center justify-between rounded-md px-2 py-2 text-sm text-slate-500">
            {item.label}
            <span className="text-[10px] uppercase">Soon</span>
        </span>
    );
}

function NavLinkItem({
    item,
    path,
    onNavigate,
    nested = false,
}: {
    item: NavItem;
    path: string;
    onNavigate?: () => void;
    nested?: boolean;
}) {
    if (!item.enabled || !item.href) {
        return <DisabledItem item={item} />;
    }

    const active = isActive(path, item.href);

    return (
        <Link
            href={item.href}
            onClick={onNavigate}
            className={`block rounded-md px-2 py-2 text-sm ${nested ? 'pl-3' : ''} ${
                active
                    ? 'bg-slate-800 font-medium text-white'
                    : 'text-slate-300 hover:bg-slate-800 hover:text-white'
            }`}
        >
            {item.label}
        </Link>
    );
}

function DropdownModule({
    item,
    path,
    onNavigate,
}: {
    item: NavItem;
    path: string;
    onNavigate?: () => void;
}) {
    const children = item.children ?? [];
    const hasActiveChild = children.some((child) => isActive(path, child.href));
    const [open, setOpen] = useState(hasActiveChild);

    // Keep the module open when navigating to one of its pages.
    useEffect(() => {
        if (hasActiveChild) {
            setOpen(true);
        }
    }, [hasActiveChild]);

    if (!item.enabled) {
        return <DisabledItem item={item} />;
    }

    const panelId = `nav-${item.label.toLowerCase().replace(/\s+/g, '-')}`;

    return (
        <div>
            <button
                type="button"
                onClick={() => setOpen((value) => !value)}
                aria-expanded={open}
                aria-controls={panelId}
                className={`flex w-full items-center justify-between rounded-md px-2 py-2 text-sm ${
                    hasActiveChild
                        ? 'font-medium text-white'
                        : 'text-slate-300 hover:bg-slate-800 hover:text-white'
                }`}
            >
                {item.label}
                <Chevron open={open} />
            </button>

            {open && (
                <ul id={panelId} className="mt-1 ml-3 space-y-1 border-l border-slate-700 pl-2">
                    {children.map((child) => (
                        <li key={child.href ?? child.label}>
                            <NavLinkItem item={child} path={path} onNavigate={onNavigate} nested />
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

export default function Sidebar({ onNavigate }: { onNavigate?: () => void }) {
    const path = usePage().url.split('?')[0];

    return (
        <nav className="flex h-full flex-col gap-6 overflow-y-auto p-4">
            <div className="px-2 text-lg font-semibold text-white">Operation ERP</div>
            {navigation.map((group) => (
                <div key={group.title}>
                    <p className="px-2 text-xs font-semibold uppercase tracking-wide text-slate-400">
                        {group.title}
                    </p>
                    <ul className="mt-2 space-y-1">
                        {group.items.map((item) => (
                            <li key={item.href ?? item.label}>
                                {item.children ? (
                                    <DropdownModule item={item} path={path} onNavigate={onNavigate} />
                                ) : (
                                    <NavLinkItem item={item} path={path} onNavigate={onNavigate} />
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </nav>
    );
}
