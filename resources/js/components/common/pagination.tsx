import { Link } from '@inertiajs/react';
import type { PageLink } from '../../types/crm';

function clean(label: string): string {
    return label.replace(/&laquo;\s*/g, '« ').replace(/\s*&raquo;/g, ' »').replace(/&amp;/g, '&');
}

type Props = {
    links: PageLink[];
    from?: number | null;
    to?: number | null;
    total?: number;
};

/** Standalone Laravel pagination bar — prefer DataTable's built-in pager when possible. */
export default function Pagination({ links, from, to, total }: Props) {
    if (links.length <= 3 && total === undefined) {
        return null;
    }

    return (
        <div className="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <p className="text-sm text-slate-500">
                {typeof from === 'number' && typeof to === 'number' && typeof total === 'number'
                    ? `Showing ${from}–${to} of ${total}`
                    : typeof total === 'number'
                      ? `${total} result${total === 1 ? '' : 's'}`
                      : null}
            </p>
            <nav aria-label="Pagination" className="flex flex-wrap gap-1">
                {links.map((link, index) =>
                    link.url ? (
                        <Link
                            key={index}
                            href={link.url}
                            preserveScroll
                            className={`min-w-8 rounded-lg px-2.5 py-1.5 text-center text-sm ${
                                link.active
                                    ? 'bg-brand-teal font-medium text-white'
                                    : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50'
                            }`}
                        >
                            {clean(link.label)}
                        </Link>
                    ) : (
                        <span key={index} className="min-w-8 px-2.5 py-1.5 text-center text-sm text-slate-300">
                            {clean(link.label)}
                        </span>
                    ),
                )}
            </nav>
        </div>
    );
}
