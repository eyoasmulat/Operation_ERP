import type { Activity } from '../../types/crm';

export default function ActivityList({ activities }: { activities: Activity[] }) {
    return (
        <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <h2 className="mb-3 text-base font-semibold text-slate-900">Follow-ups and activity</h2>
            {activities.length === 0 ? (
                <p className="text-sm text-slate-500">Nothing recorded yet.</p>
            ) : (
                <ul className="divide-y divide-slate-100">
                    {activities.map((activity) => (
                        <li key={activity.id} className="py-2 text-sm text-slate-700">
                            <span className="font-medium text-slate-900">{activity.subject}</span>
                            <span className="ml-2 text-slate-500">
                                {activity.type}
                                {activity.due_at ? `, due ${activity.due_at}` : ''}
                                {activity.completed_at ? `, done ${activity.completed_at}` : ''}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
