import { Link } from '@inertiajs/react';
import type { PageLink } from '../../types/crm';

function clean(label: string): string {
    return label.replace(/&laquo;\s*/, '« ').replace(/\s*&raquo;/, ' »');
}

export default function Pagination({ links }: { links: PageLink[] }) {
    if (links.length <= 3) {
        return null;
    }

    return (
        <nav aria-label="Pagination" className="mt-4 flex flex-wrap gap-1">
            {links.map((link, index) =>
                link.url ? (
                    <Link
                        key={index}
                        href={link.url}
                        preserveScroll
                        className={`rounded-md px-3 py-1 text-sm ${
                            link.active
                                ? 'bg-indigo-600 text-white'
                                : 'bg-white text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50'
                        }`}
                    >
                        {clean(link.label)}
                    </Link>
                ) : (
                    <span key={index} className="px-3 py-1 text-sm text-slate-400">
                        {clean(link.label)}
                    </span>
                ),
            )}
        </nav>
    );
}
