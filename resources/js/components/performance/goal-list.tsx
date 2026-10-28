import { Badge } from '@/components/access/ui';
import { PercentBar } from '@/components/performance/progress-row';
import type { GoalRow } from '@/types/performance';

const tone = (status: string) =>
    status === 'achieved' || status === 'agreed' ? 'green' : status === 'missed' ? 'red' : status === 'proposed' || status === 'partially_achieved' ? 'amber' : status === 'in_progress' ? 'indigo' : 'slate';

const label = (status: string) => status.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());

export const goalTarget = (goal: GoalRow) =>
    goal.measure_type === 'boolean' ? 'Done / not done' : goal.measure_type === 'milestone' ? 'Milestones (% done)' : `${goal.target_value ?? '—'} ${goal.unit ?? (goal.measure_type === 'percentage' ? '%' : '')}`.trim();

/** Read-only list of goals with derived progress (title, bar, percent, status). Progress is calculated from updates, never typed. */
export default function GoalList({ goals, empty }: { goals: GoalRow[]; empty: string }) {
    if (goals.length === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <ul className="space-y-4">
            {goals.map((goal) => (
                <li key={goal.id} className="grid items-center gap-x-4 gap-y-2 sm:grid-cols-[minmax(0,1fr)_auto_auto]">
                    <div className="min-w-0">
                        <p className="truncate text-sm font-bold text-foreground">
                            {goal.type === 'team' && <span className="mr-2 text-xs font-semibold text-muted-foreground">Team</span>}
                            {goal.title}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Target: {goalTarget(goal)}
                            {goal.weight !== null && ` · weight ${goal.weight}%`} · due {goal.deadline ?? '—'}
                            {goal.overdue && <span className="ml-1 font-semibold text-destructive">overdue</span>}
                        </p>
                    </div>
                    {goal.progress_percent !== null ? <PercentBar percent={goal.progress_percent} className="w-36" /> : <span className="hidden sm:block" />}
                    <Badge tone={tone(goal.status)}>{label(goal.status)}</Badge>
                </li>
            ))}
        </ul>
    );
}
