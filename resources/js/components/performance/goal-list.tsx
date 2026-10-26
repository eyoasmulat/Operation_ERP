import { Badge } from '@/components/access/ui';
import type { GoalRow } from '@/types/performance';

const tone = (status: string) => (status === 'achieved' ? 'green' : status === 'missed' ? 'red' : status === 'proposed' || status === 'partially_achieved' ? 'amber' : 'slate');

export const goalTarget = (goal: GoalRow) =>
    goal.measure_type === 'boolean' ? 'Done / not done' : goal.measure_type === 'milestone' ? 'Milestones (% done)' : `${goal.target_value ?? '—'} ${goal.unit ?? (goal.measure_type === 'percentage' ? '%' : '')}`.trim();

/** Read-only list of goals with derived progress. Progress is calculated from updates, never typed. */
export default function GoalList({ goals, empty }: { goals: GoalRow[]; empty: string }) {
    if (goals.length === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <ul className="space-y-3">
            {goals.map((goal) => (
                <li key={goal.id} className="rounded-xl border border-border p-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="font-medium">
                            {goal.type === 'team' && <span className="mr-2 text-xs text-muted-foreground">Team</span>}
                            {goal.title}
                        </span>
                        <Badge tone={tone(goal.status)}>{goal.status.replace(/_/g, ' ')}</Badge>
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Target: {goalTarget(goal)}
                        {goal.weight !== null && ` · weight ${goal.weight}%`} · due {goal.deadline ?? '—'}
                        {goal.overdue && <span className="ml-1 font-semibold text-destructive">overdue</span>}
                    </p>
                    {goal.progress_percent !== null && (
                        <div className="mt-2" role="progressbar" aria-valuenow={goal.progress_percent} aria-valuemin={0} aria-valuemax={100} aria-label={`Progress of ${goal.title}`}>
                            <div className="h-2 overflow-hidden rounded-full bg-muted">
                                <div className="h-2 rounded-full bg-primary" style={{ width: `${goal.progress_percent}%` }} />
                            </div>
                            <span className="text-xs text-muted-foreground">{goal.progress_percent}% of target</span>
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}
