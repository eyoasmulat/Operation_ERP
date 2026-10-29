import type { Activity } from '../../types/crm';

export default function ActivityList({ activities }: { activities: Activity[] }) {
    return (
        <section className="rounded-2xl border border-border bg-card p-6">
            <h2 className="mb-3 text-lg font-bold text-foreground">Recent activity</h2>
            {activities.length === 0 ? (
                <p className="text-sm text-muted-foreground">Nothing recorded yet.</p>
            ) : (
                <ul className="space-y-2">
                    {activities.map((activity) => (
                        <li key={activity.id} className="rounded-[10px] bg-background px-3.5 py-2.5 text-sm text-foreground">
                            <span className="font-semibold">{activity.subject}</span>
                            <span className="ml-2 text-muted-foreground">
                                {String(activity.type).replaceAll('_', ' ')}
                                {activity.due_at ? ` · due ${activity.due_at}` : ''}
                                {activity.completed_at ? ` · done ${activity.completed_at}` : ''}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
