import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type Crumb = { label: string; href?: string };

export type DetailTab = { key: string; label: string; count?: number | null; href?: string };

type Props = {
    breadcrumbs: Crumb[];
    /** Text shown inside the square avatar, e.g. the first letter of the name. */
    avatar: string;
    title: string;
    /** Badges drawn right of the title (status, priority, flags). */
    badges?: ReactNode;
    /** One muted line under the title. */
    meta?: ReactNode;
    /** People avatars + buttons on the right. */
    actions?: ReactNode;
    tabs?: DetailTab[];
    activeTab?: string;
    onTabChange?: (key: string) => void;
};

/** Initials for a small round avatar ("Meron Alemu" -> "MA"). */
export const initialsOf = (name: string | null | undefined): string => {
    const parts = (name ?? '').trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
        return '–';
    }

    return (parts.length === 1 ? parts[0].slice(0, 2) : parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
};

export function Avatar({ name, className }: { name: string | null | undefined; className?: string }) {
    return (
        <span title={name ?? ''} className={cn('inline-grid size-7 place-items-center rounded-full bg-secondary text-[11px] font-bold text-secondary-foreground', className)}>
            {initialsOf(name)}
        </span>
    );
}

/** Overlapping team avatars, with a "+N" chip when there are more than `max`. */
export function AvatarStack({ names, max = 4 }: { names: (string | null)[]; max?: number }) {
    const shown = names.slice(0, max);
    const extra = names.length - shown.length;

    return (
        <div className="flex items-center -space-x-1.5">
            {shown.map((name, index) => (
                <Avatar key={index} name={name} className="ring-2 ring-card" />
            ))}
            {extra > 0 && <span className="inline-grid size-7 place-items-center rounded-full bg-muted text-[11px] font-bold text-muted-foreground ring-2 ring-card">+{extra}</span>}
        </div>
    );
}

export function Breadcrumbs({ items, className }: { items: Crumb[]; className?: string }) {
    return (
        <nav aria-label="Breadcrumb" className={cn('flex flex-wrap items-center gap-1 text-sm text-muted-foreground', className)}>
            {items.map((item, index) => (
                <span key={index} className="inline-flex items-center gap-1">
                    {index > 0 && <ChevronRight className="size-3.5 opacity-60" aria-hidden />}
                    {item.href && index < items.length - 1 ? (
                        <Link href={item.href} className="hover:underline">
                            {item.label}
                        </Link>
                    ) : (
                        <span className={index === items.length - 1 ? 'font-semibold' : undefined}>{item.label}</span>
                    )}
                </span>
            ))}
        </nav>
    );
}

/**
 * The header card used by every module's "show" page (see the Figma "Project detail" frame):
 * breadcrumbs, a square avatar, title + badges, a muted meta line, actions on the right and a tab bar.
 */
export default function DetailHeader({ breadcrumbs, avatar, title, badges, meta, actions, tabs, activeTab, onTabChange }: Props) {
    return (
        <div className="space-y-4">
            <section className="relative overflow-hidden rounded-2xl border border-border bg-card shadow-card">
                {/* Band: the same chapter-opening as index pages, so detail pages match. */}
                <div className="card-band relative overflow-hidden border-b border-[#DCE7F5] px-6 pt-6 pb-5">
                    <span className="absolute inset-x-0 top-0 h-1 bg-linear-to-r from-[#0057C6] to-[#4DA3FF]" aria-hidden="true" />
                    <div className="relative z-10 space-y-3">
                        {breadcrumbs && breadcrumbs.length > 0 && (
                            <Breadcrumbs
                                items={breadcrumbs}
                                className="text-xs text-[#5B6B86] [&_a]:text-[#5B6B86] [&_a:hover]:text-[#0057C6] [&_span.font-semibold]:text-[#0A1F44]"
                            />
                        )}
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div className="flex min-w-0 items-center gap-4">
                                <span
                                    aria-hidden
                                    className="grid size-12 shrink-0 place-items-center rounded-xl bg-linear-to-br from-[#0057C6] to-[#4DA3FF] text-xl font-black text-white shadow-xs"
                                >
                                    {avatar.slice(0, 1).toUpperCase()}
                                </span>
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h1 className="truncate text-2xl font-black tracking-tight text-[#0A1F44]">{title}</h1>
                                        {badges}
                                    </div>
                                    {meta && <div className="mt-1 text-sm text-[#5B6B86]">{meta}</div>}
                                </div>
                            </div>

                            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                        </div>
                    </div>
                </div>

                {tabs && tabs.length > 0 && (
                    <div role="tablist" className="flex items-center gap-1.5 overflow-x-auto border-t border-border bg-(--ait-card-header-well) px-6 py-2">
                        {tabs.map((tab) => {
                            const active = tab.key === activeTab;
                            const tabClasses = cn(
                                'inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm whitespace-nowrap transition-all duration-150',
                                active
                                    ? 'border border-[#C8DCF8] bg-white font-bold text-primary shadow-xs'
                                    : 'font-semibold text-muted-foreground hover:bg-white/60 hover:text-foreground',
                            );
                            const tabContent = (
                                <>
                                    {tab.label}
                                    {tab.count !== undefined && tab.count !== null && (
                                        <span
                                            className={cn(
                                                'rounded-md px-1.5 text-xs font-semibold',
                                                active ? 'bg-secondary text-primary' : 'bg-muted text-muted-foreground',
                                            )}
                                        >
                                            {tab.count}
                                        </span>
                                    )}
                                </>
                            );

                            if (tab.href) {
                                return (
                                    <Link
                                        key={tab.key}
                                        href={tab.href}
                                        role="tab"
                                        aria-selected={active}
                                        className={tabClasses}
                                    >
                                        {tabContent}
                                    </Link>
                                );
                            }

                            return (
                                <button
                                    key={tab.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    onClick={() => onTabChange?.(tab.key)}
                                    className={tabClasses}
                                >
                                    {tabContent}
                                </button>
                            );
                        })}
                    </div>
                )}
            </section>
        </div>
    );
}
