import { type ReactNode, useMemo } from 'react';
import { HoverCard, HoverCardContent, HoverCardTrigger } from '@/components/shadcn/popover';
import { cn } from '@/lib/utils';

export type MeetingHoverData = {
    title: string;
    date?: string | null;
    start?: string | null;
    end?: string | null;
    starts_at?: string | null;
    ends_at?: string | null;
    school_name?: string | null;
    assigned_name?: string | null;
    assigned_by?: string | null;
    created_at?: string | null;
    updated_at?: string | null;
    updated_by_name?: string | null;
};

interface MeetingEventHoverCardProps {
    data: MeetingHoverData;
    children: ReactNode;
    asChild?: boolean;
    className?: string;
}

function parseDateTime(
    dateStr?: string | null,
    timeOrIsoStr?: string | null,
): Date | null {
    if (!timeOrIsoStr && !dateStr) return null;

    if (timeOrIsoStr && timeOrIsoStr.includes('T')) {
        const d = new Date(timeOrIsoStr);
        return isNaN(d.getTime()) ? null : d;
    }

    if (dateStr && timeOrIsoStr) {
        const cleanTime = timeOrIsoStr.length === 5 ? `${timeOrIsoStr}:00` : timeOrIsoStr;
        const d = new Date(`${dateStr}T${cleanTime}`);
        if (!isNaN(d.getTime())) return d;
    }

    if (dateStr) {
        const d = new Date(`${dateStr}T00:00:00`);
        return isNaN(d.getTime()) ? null : d;
    }

    return null;
}

function formatClockTime(date: Date): string {
    let hours = date.getHours();
    const minutes = date.getMinutes();
    const ampm = hours >= 12 ? 'pm' : 'am';
    hours = hours % 12;
    hours = hours ? hours : 12;
    const minutesStr = minutes < 10 ? `0${minutes}` : `${minutes}`;
    return `${hours}:${minutesStr}${ampm}`;
}

function formatHeaderDateTime(
    startDate: Date | null,
    endDate: Date | null,
    rawDate?: string | null,
): string {
    if (!startDate) {
        return rawDate || '';
    }

    const weekdayMonthDay = startDate.toLocaleDateString('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    });

    const hasTime = startDate.getHours() !== 0 || startDate.getMinutes() !== 0;
    if (!hasTime && !endDate) {
        return weekdayMonthDay;
    }

    const startClock = formatClockTime(startDate);
    if (endDate) {
        const endClock = formatClockTime(endDate);
        return `${weekdayMonthDay}, ${startClock} – ${endClock}`;
    }

    return `${weekdayMonthDay}, ${startClock}`;
}

function formatTimeAgo(dateStr: string): string {
    const d = new Date(dateStr);
    if (isNaN(d.getTime())) return '';
    const now = new Date();
    const diffMs = now.getTime() - d.getTime();
    if (diffMs < 0) return 'just now';

    const diffMinutes = Math.floor(diffMs / (1000 * 60));
    const diffHours = Math.floor(diffMs / (1000 * 60 * 60));
    const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));

    if (diffMinutes < 60) {
        return `${Math.max(1, diffMinutes)}m ago`;
    }
    if (diffHours < 24) {
        return `${diffHours}h ago`;
    }
    if (diffDays < 30) {
        return `${diffDays}d ago`;
    }
    const diffMonths = Math.floor(diffDays / 30);
    return `${diffMonths}mo ago`;
}

function formatRelativeToStart(targetStr: string, startDate: Date | null): string {
    if (!startDate) return '';
    const target = new Date(targetStr);
    if (isNaN(target.getTime()) || isNaN(startDate.getTime())) return '';

    const diffMs = startDate.getTime() - target.getTime();
    const isBefore = diffMs >= 0;
    const absDiff = Math.abs(diffMs);

    const diffMinutes = Math.floor(absDiff / (1000 * 60));
    const diffHours = Math.floor(absDiff / (1000 * 60 * 60));
    const diffDays = Math.floor(absDiff / (1000 * 60 * 60 * 24));

    let timeSpan = '';
    if (diffMinutes < 60) {
        const val = Math.max(1, diffMinutes);
        timeSpan = `${val} ${val === 1 ? 'minute' : 'minutes'}`;
    } else if (diffHours < 24) {
        timeSpan = `${diffHours} ${diffHours === 1 ? 'hour' : 'hours'}`;
    } else if (diffDays < 30) {
        timeSpan = `${diffDays} ${diffDays === 1 ? 'day' : 'days'}`;
    } else {
        const diffMonths = Math.floor(diffDays / 30);
        timeSpan = `${diffMonths} ${diffMonths === 1 ? 'month' : 'months'}`;
    }

    return isBefore ? `${timeSpan} before start` : `${timeSpan} after start`;
}

export default function MeetingEventHoverCard({
    data,
    children,
    asChild = true,
    className,
}: MeetingEventHoverCardProps) {
    const {
        title,
        date,
        start,
        end,
        starts_at,
        ends_at,
        school_name,
        assigned_name,
        assigned_by,
        created_at,
        updated_at,
        updated_by_name,
    } = data;

    const startDate = useMemo(
        () => parseDateTime(date, starts_at || start),
        [date, starts_at, start],
    );

    const endDate = useMemo(
        () => parseDateTime(date, ends_at || end),
        [date, ends_at, end],
    );

    const dateTimeDisplay = useMemo(
        () => formatHeaderDateTime(startDate, endDate, date),
        [startDate, endDate, date],
    );

    const createdInfo = useMemo(() => {
        if (!created_at) return null;
        const ago = formatTimeAgo(created_at);
        const rel = formatRelativeToStart(created_at, startDate);
        if (!ago) return null;
        return rel ? `Created ${ago} (${rel})` : `Created ${ago}`;
    }, [created_at, startDate]);

    const editedInfo = useMemo(() => {
        if (!updated_at) return null;
        if (created_at) {
            const c = new Date(created_at).getTime();
            const u = new Date(updated_at).getTime();
            // Don't show edited line if updated_at is within 60s of created_at
            if (Math.abs(u - c) < 60_000) {
                return null;
            }
        }
        const ago = formatTimeAgo(updated_at);
        const rel = formatRelativeToStart(updated_at, startDate);
        const editor = updated_by_name || assigned_by || 'Someone';
        if (!ago) return null;
        return rel ? `${editor} edited ${ago} (${rel})` : `${editor} edited ${ago}`;
    }, [updated_at, created_at, updated_by_name, assigned_by, startDate]);

    return (
        <HoverCard openDelay={100} closeDelay={120}>
            <HoverCardTrigger asChild={asChild} className={className}>
                {children}
            </HoverCardTrigger>
            <HoverCardContent
                side="top"
                align="start"
                sideOffset={8}
                avoidCollisions
                className={cn(
                    'w-80 max-w-[calc(100vw-2rem)] select-none rounded-xl border border-slate-700/80 bg-[#151e2b] p-4 text-left shadow-2xl text-slate-100 pointer-events-none z-50',
                )}
            >
                {/* Title */}
                <h4 className="text-[14px] font-bold leading-snug text-white line-clamp-3">
                    {title}
                </h4>

                {/* Date & Time range */}
                {dateTimeDisplay && (
                    <div className="mt-1 text-[12px] font-medium text-slate-400">
                        {dateTimeDisplay}
                    </div>
                )}

                {/* School & Assignment details */}
                <div className="mt-3 space-y-1 text-[12px]">
                    {school_name && (
                        <div className="leading-snug">
                            <span className="text-slate-400">School: </span>
                            <span className="font-semibold text-white">{school_name}</span>
                        </div>
                    )}

                    {assigned_name && (
                        <div className="leading-snug">
                            <span className="text-slate-400">Assigned to: </span>
                            <span className="font-medium text-slate-100">{assigned_name}</span>
                        </div>
                    )}

                    {assigned_by && (
                        <div className="leading-snug">
                            <span className="text-slate-400">Assigned by: </span>
                            <span className="font-medium text-slate-100">{assigned_by}</span>
                        </div>
                    )}
                </div>

                {/* Audit creation and edited logs */}
                {(createdInfo || editedInfo) && (
                    <div className="mt-3 space-y-1 text-[11.5px] text-slate-300">
                        {createdInfo && <div className="leading-snug">{createdInfo}</div>}
                        {editedInfo && <div className="leading-snug">{editedInfo}</div>}
                    </div>
                )}
            </HoverCardContent>
        </HoverCard>
    );
}

