import { cn } from '@/lib/utils';

/**
 * A leave allowance bar: the dark part is already used, the light part is pending (or the request being made),
 * the rest of the track is what is left. Values are in days; a missing total draws an empty track.
 */
export default function BalanceBar({ total, used, pending, className, label }: { total: number | null; used: number; pending: number; className?: string; label: string }) {
    const percent = (value: number) => (total && total > 0 ? Math.max(0, Math.min(100, (value / total) * 100)) : 0);
    const usedPercent = percent(used);
    const pendingPercent = Math.min(percent(pending), 100 - usedPercent);

    return (
        <div
            role="progressbar"
            aria-label={label}
            aria-valuemin={0}
            aria-valuemax={total ?? 0}
            aria-valuenow={Math.min(used + pending, total ?? 0)}
            className={cn('flex h-2 w-full overflow-hidden rounded-full bg-secondary', className)}
        >
            <span className="h-full bg-primary" style={{ width: `${usedPercent}%` }} />
            <span className="h-full bg-primary/40" style={{ width: `${pendingPercent}%` }} />
        </div>
    );
}
