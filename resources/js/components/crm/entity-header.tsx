import type { ReactNode } from 'react';

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

/** Avatar, name, small second line and an optional badge: the top row of a detail card. */
export default function EntityHeader({ name, subline, badge }: { name: string; subline?: string | null; badge?: ReactNode }) {
    return (
        <div className="mb-5 flex items-center justify-between gap-3">
            <div className="flex min-w-0 items-center gap-3">
                <span className="grid size-10 shrink-0 place-items-center rounded-full bg-secondary text-sm font-bold text-primary">
                    {initials(name)}
                </span>
                <div className="min-w-0">
                    <p className="truncate font-bold text-foreground">{name}</p>
                    {subline && <p className="truncate text-[13px] text-muted-foreground">{subline}</p>}
                </div>
            </div>
            {badge}
        </div>
    );
}
