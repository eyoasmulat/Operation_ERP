import { cn } from '@/lib/utils';

const STAGES = [
    ['self_assessment', 'Self-assessment'],
    ['manager_assessment', 'Manager assessment'],
    ['pending_approval', 'Approval'],
    ['released', 'Released'],
] as const;

const ORDER: Record<string, number> = { draft: -1, self_assessment: 0, manager_assessment: 1, returned: 1, pending_approval: 2, approved: 2.5, released: 3, cancelled: -1 };

/** Where a review is in the process (the four small pills of the design). Read-only; the buttons live in the review workspace. */
export default function StageStepper({ status, selfRequired = true }: { status: string; selfRequired?: boolean }) {
    const current = ORDER[status] ?? -1;

    return (
        <ol className="flex flex-wrap gap-2 text-xs" aria-label="Review progress">
            {STAGES.filter(([key]) => selfRequired || key !== 'self_assessment').map(([key, label]) => {
                const position = ORDER[key];
                const state = current > position ? 'done' : current >= position && status !== 'cancelled' ? 'current' : 'todo';

                return (
                    <li
                        key={key}
                        aria-current={state === 'current' ? 'step' : undefined}
                        className={cn(
                            'inline-flex h-7 items-center rounded-full px-3 font-semibold',
                            state === 'done' && 'bg-secondary text-secondary-foreground',
                            state === 'current' && 'bg-primary text-primary-foreground',
                            state === 'todo' && 'bg-muted text-muted-foreground',
                        )}
                    >
                        {label}
                    </li>
                );
            })}
        </ol>
    );
}
