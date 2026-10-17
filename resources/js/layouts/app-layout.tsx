import { useState, type ReactNode } from 'react';
import Sidebar from '../components/layout/sidebar';
import TopNav from '../components/layout/top-nav';

export default function AppLayout({ children }: { children: ReactNode }) {
    const [mobileOpen, setMobileOpen] = useState(false);

    return (
        <div className="min-h-screen bg-slate-50">
            <aside className="fixed inset-y-0 left-0 hidden w-64 bg-slate-900 md:block">
                <Sidebar />
            </aside>

            {mobileOpen && (
                <div className="fixed inset-0 z-40 md:hidden">
                    <div className="absolute inset-0 bg-black/40" onClick={() => setMobileOpen(false)} />
                    <aside className="absolute inset-y-0 left-0 w-64 bg-slate-900">
                        <Sidebar onNavigate={() => setMobileOpen(false)} />
                    </aside>
                </div>
            )}

            <div className="md:pl-64">
                <TopNav onMenuClick={() => setMobileOpen(true)} />
                <main className="p-4 md:p-6">{children}</main>
            </div>
        </div>
    );
}