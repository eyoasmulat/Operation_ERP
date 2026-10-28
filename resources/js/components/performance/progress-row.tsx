import { Progress } from '@/components/shadcn/progress';

/** "Self-assessment  ▬▬▬▬▬▬  12": a label, a bar and the number it stands for. */
export function ProgressRow({ label, value, total, display }: { label: string; value: number; total: number; display?: string }) {
    const percent = total > 0 ? Math.min(100, Math.round((value / total) * 100)) : 0;

    return (
        <div className="grid grid-cols-[minmax(0,8.5rem)_minmax(0,1fr)_2.5rem] items-center gap-3 text-sm">
            <span className="leading-tight font-medium text-foreground">{label}</span>
            <Progress value={percent} aria-label={`${label}: ${display ?? value}`} />
            <span className="text-right font-bold text-foreground">{display ?? value}</span>
        </div>
    );
}

/** A thin bar with its percentage, used inside lists (goals, development plan). */
export function PercentBar({ percent, className = 'w-36' }: { percent: number | null; className?: string }) {
    const value = percent === null ? 0 : Math.max(0, Math.min(100, Math.round(percent)));

    return (
        <span className="inline-flex items-center gap-3">
            <Progress value={value} className={className} aria-label={`${value}%`} />
            <span className="w-10 text-sm font-bold text-foreground">{value}%</span>
        </span>
    );
}
