import { Link, usePage } from '@inertiajs/react';
import { navigation } from '../../lib/navigation';

export default function Sidebar({ onNavigate }: { onNavigate?: () => void }) {
    const path = usePage().url.split('?')[0];

    return (
        <nav className="flex h-full flex-col gap-6 overflow-y-auto p-4">
            <div className="px-2 text-lg font-semibold text-white">Operation ERP</div>
            {navigation.map((group) => (
                <div key={group.title}>
                    <p className="px-2 text-xs font-semibold uppercase tracking-wide text-slate-400">
                        {group.title}
                    </p>
                    <ul className="mt-2 space-y-1">
                        {group.items.map((item) => {
                            if (!item.enabled) {
                                return (
                                    <li key={item.href}>
                                        <span className="flex cursor-not-allowed items-center justify-between rounded-md px-2 py-2 text-sm text-slate-500">
                                            {item.label}
                                            <span className="text-[10px] uppercase">Soon</span>
                                        </span>
                                    </li>
                                );
                            }

                            const active = path === item.href || path.startsWith(`${item.href}/`);

                            return (
                                <li key={item.href}>
                                    <Link
                                        href={item.href}
                                        onClick={onNavigate}
                                        className={`block rounded-md px-2 py-2 text-sm ${
                                            active
                                                ? 'bg-slate-800 font-medium text-white'
                                                : 'text-slate-300 hover:bg-slate-800 hover:text-white'
                                        }`}
                                    >
                                        {item.label}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ))}
        </nav>
    );
}