import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type Tone = 'green' | 'amber' | 'red' | 'blue' | 'purple' | 'neutral';

const toneClasses: Record<Tone, string> = {
    green: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    amber: 'bg-amber-500/10 text-amber-700 dark:text-amber-400',
    red: 'bg-red-500/10 text-red-700 dark:text-red-400',
    blue: 'bg-blue-500/10 text-[#075db8] dark:text-blue-400',
    purple: 'bg-violet-500/10 text-violet-700 dark:text-violet-400',
    neutral: 'bg-muted text-muted-foreground',
};

export function Badge({ tone = 'neutral', children }: { tone?: Tone; children: ReactNode }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold whitespace-nowrap',
                toneClasses[tone]
            )}
        >
            {children}
        </span>
    );
}

export function Notice({ children }: { children: ReactNode }) {
    return (
        <div className="mt-3 rounded-lg border-l-[3px] border-amber-400 bg-[#eef6ff] px-3 py-2.5 text-xs leading-relaxed text-[#315c84] dark:bg-blue-950/20 dark:text-blue-300">
            {children}
        </div>
    );
}

export type WorkflowStep = {
    label: string;
    note?: string;
    state?: 'done' | 'current';
};

export function Workflow({ steps }: { steps: WorkflowStep[] }) {
    return (
        <div className="flex gap-0 overflow-x-auto py-3">
            {steps.map((step, index) => (
                <div key={`${step.label}-${index}`} className="relative min-w-[115px] flex-1 text-center">
                    {index < steps.length - 1 && (
                        <span aria-hidden="true" className="absolute top-[15px] right-[-40%] left-[60%] h-0.5 bg-border" />
                    )}
                    <span
                        className={cn(
                            'relative z-10 mx-auto mb-1.5 grid size-8 place-items-center rounded-full border-2 text-sm font-extrabold',
                            step.state === 'done' &&
                                'border-emerald-300 bg-emerald-50 text-emerald-600 dark:border-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-400',
                            step.state === 'current' &&
                                'border-blue-300 bg-blue-50 text-[#075db8] dark:border-blue-700 dark:bg-blue-950/30 dark:text-blue-400',
                            !step.state && 'border-border bg-muted text-muted-foreground'
                        )}
                    >
                        {step.state === 'done' ? '✓' : index + 1}
                    </span>
                    <span className="block text-[11px] font-bold text-foreground">{step.label}</span>
                    {step.note && <span className="block text-[10px] text-muted-foreground">{step.note}</span>}
                </div>
            ))}
        </div>
    );
}

export function Panel({
    title,
    subtitle,
    right,
    children,
    className,
}: {
    title?: string;
    subtitle?: string;
    right?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('min-w-0 rounded-xl border border-border bg-card p-4 shadow-xs', className)}>
            {(title || right) && (
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        {title && <h2 className="text-base font-bold text-foreground">{title}</h2>}
                        {subtitle && <p className="text-[11px] text-muted-foreground">{subtitle}</p>}
                    </div>
                    {right}
                </div>
            )}
            {children}
        </section>
    );
}

export const selectClass =
    'h-10 w-full min-w-0 rounded-xl border border-input bg-card px-3 text-sm text-foreground shadow-2xs outline-none transition hover:border-primary/40 focus-visible:border-primary focus-visible:ring-3 focus-visible:ring-primary/15';

export const tableClass =
    'w-full border-collapse text-left text-sm whitespace-nowrap [&_tbody_tr:hover]:bg-muted/20';

export const thClass =
    'border-b border-border bg-muted/40 px-3 py-2.5 text-[10px] font-bold tracking-[0.07em] text-muted-foreground uppercase';

export const tdClass = 'border-b border-border px-3 py-2.5 align-middle text-foreground last:border-0';

export function EmptyRow({ colSpan, children }: { colSpan: number; children: ReactNode }) {
    return (
        <tr>
            <td colSpan={colSpan} className="px-3 py-10 text-center text-sm text-muted-foreground">
                {children}
            </td>
        </tr>
    );
}
