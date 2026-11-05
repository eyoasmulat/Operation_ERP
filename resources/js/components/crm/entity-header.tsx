import type { ReactNode } from 'react';

function initials(name?: string | null): string {
    if (!name || typeof name !== 'string') {
        return '?';
    }
    return (
        name
            .trim()
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part[0]?.toUpperCase() ?? '')
            .join('') || '?'
    );
}

type Props = {
    name?: string | null;
    title?: string | null;
    subline?: string | null;
    subtitle?: string | null;
    badge?: ReactNode;
};

/** Avatar, name, small second line and an optional badge: the top row of a detail card. */
export default function EntityHeader({ name, title, subline, subtitle, badge }: Props) {
    const displayName = (name ?? title ?? '').trim();
    const displaySubline = subline ?? subtitle ?? null;

    return (
        <div className="mb-5 flex items-center justify-between gap-3">
            <div className="flex min-w-0 items-center gap-3">
                <span className="grid size-10 shrink-0 place-items-center rounded-full bg-secondary text-sm font-bold text-primary">
                    {initials(displayName)}
                </span>
                <div className="min-w-0">
                    <p className="truncate font-bold text-foreground">{displayName || '—'}</p>
                    {displaySubline && <p className="truncate text-[13px] text-muted-foreground">{displaySubline}</p>}
                </div>
            </div>
            {badge}
        </div>
    );
}
