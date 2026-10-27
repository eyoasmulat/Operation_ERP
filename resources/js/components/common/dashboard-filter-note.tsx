import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';

/** Shown on a list page opened from the dashboard so people can see (and drop) the filter that was applied for them. */
export default function DashboardFilterNote({ label, clearHref }: { label: string; clearHref: string }) {
    return (
        <div className="flex items-center gap-2 rounded-xl border border-primary/30 bg-primary/5 px-3 py-2 text-sm" role="status">
            <span>
                Showing <span className="font-semibold">{label}</span>
            </span>
            <Link href={clearHref} className="ml-auto inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline">
                <X className="size-3" aria-hidden /> Clear
            </Link>
        </div>
    );
}
