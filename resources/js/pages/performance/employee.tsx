import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Table } from '@/components/access/ui';
import ReviewStatusBadge from '@/components/performance/review-status';
import { Button } from '@/components/shadcn/button';

type HistoryProps = {
    employee: { id: number; name: string; number: string };
    reviews: {
        id: number;
        title: string;
        period_start: string;
        period_end: string;
        status: string;
        overall_rating: number | null;
        reviewer: string | null;
        goals_total: number;
        goals_achieved: number;
    }[];
    rating_labels: Record<string, string>;
    can: { create: boolean };
};

export default function PerformanceEmployee() {
    const { employee, reviews, rating_labels, can } = usePage<HistoryProps>().props;

    return (
        <AccessShell
            title={`Review history: ${employee.name}`}
            description={`Employee ${employee.number}. Previous reviews, ratings and goals.`}
            actions={
                can.create && (
                    <Button asChild>
                        <Link href={`/performance/create?employee=${employee.id}`}>
                            <Plus /> New review
                        </Link>
                    </Button>
                )
            }
        >
            <Link href="/performance" className="text-sm font-medium text-primary hover:underline">
                Back to performance
            </Link>

            {reviews.length === 0 ? (
                <p className="rounded-2xl border border-border bg-card p-6 text-sm text-muted-foreground">No reviews yet.</p>
            ) : (
                <Table>
                    <thead className="bg-muted/50 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                        <tr>
                            <th className="px-4 py-3">Review</th>
                            <th className="px-4 py-3">Period</th>
                            <th className="px-4 py-3">Status</th>
                            <th className="px-4 py-3">Overall rating</th>
                            <th className="px-4 py-3">Goals achieved</th>
                            <th className="px-4 py-3">Reviewer</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {reviews.map((review) => (
                            <tr key={review.id}>
                                <td className="px-4 py-3">
                                    <Link href={`/performance/${review.id}`} className="font-semibold text-primary hover:underline">
                                        {review.title}
                                    </Link>
                                </td>
                                <td className="px-4 py-3 whitespace-nowrap">
                                    {review.period_start} → {review.period_end}
                                </td>
                                <td className="px-4 py-3">
                                    <ReviewStatusBadge status={review.status} />
                                </td>
                                <td className="px-4 py-3">{review.overall_rating === null ? '—' : `${review.overall_rating} · ${rating_labels[review.overall_rating]}`}</td>
                                <td className="px-4 py-3">
                                    {review.goals_achieved} / {review.goals_total}
                                </td>
                                <td className="px-4 py-3">{review.reviewer ?? '—'}</td>
                            </tr>
                        ))}
                    </tbody>
                </Table>
            )}
        </AccessShell>
    );
}
