import { Calendar, CheckCircle2, Clock, Mail, MessageSquare, Phone } from 'lucide-react';
import type { Activity } from '../../types/crm';
import SectionCard from './section-card';

const iconForType = (type?: string) => {
    switch (type) {
        case 'call':
            return Phone;
        case 'meeting':
            return Calendar;
        case 'email':
            return Mail;
        case 'task':
        case 'follow_up':
            return CheckCircle2;
        default:
            return MessageSquare;
    }
};

export default function ActivityList({ activities }: { activities: Activity[] }) {
    return (
        <SectionCard
            title="Recent activity"
            subtitle="Logged interactions and follow-ups"
            badge={activities.length > 0 ? `${activities.length} total` : undefined}
        >
            {activities.length === 0 ? (
                <div className="flex flex-col items-center justify-center py-6 text-center text-sm text-muted-foreground">
                    <Clock className="mb-2 size-7 text-primary/30" />
                    <p className="font-semibold text-foreground">Nothing recorded yet</p>
                    <p className="text-xs">No logged calls, meetings, or notes for this record.</p>
                </div>
            ) : (
                <ul className="space-y-2">
                    {activities.map((activity) => {
                        const Icon = iconForType(String(activity.type));
                        const isDone = Boolean(activity.completed_at);

                        return (
                            <li
                                key={activity.id}
                                className="flex items-start gap-3 rounded-xl border border-border/70 bg-card p-3 shadow-2xs transition-colors hover:bg-muted/20"
                            >
                                <div className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                    <Icon className="size-4" />
                                </div>
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center justify-between gap-1">
                                        <span className="text-sm font-semibold text-foreground">{activity.subject}</span>
                                        <span className="text-xs font-semibold capitalize text-primary">
                                            {String(activity.type).replaceAll('_', ' ')}
                                        </span>
                                    </div>
                                    <div className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        {activity.due_at && <span>Due: {activity.due_at}</span>}
                                        {activity.completed_at && (
                                            <span className="font-medium text-emerald-600">Completed: {activity.completed_at}</span>
                                        )}
                                        {!isDone && activity.due_at && (
                                            <span className="rounded-full bg-amber-500/10 px-1.5 py-0.2 text-[10px] font-bold text-amber-700">
                                                Pending
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </SectionCard>
    );
}
