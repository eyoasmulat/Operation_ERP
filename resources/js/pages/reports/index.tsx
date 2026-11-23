import { Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    ArrowRight,
    ArrowUpRight,
    BarChart3,
    FileText,
    FolderKanban,
    RefreshCw,
    Search,
    Target,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';
import EmptyState from '../../components/common/empty-state';
import PageHeader from '../../components/common/page-header';
import AppLayout from '../../layouts/app-layout';

type Report = { key: string; title: string; description: string; group: string };
type Group = { name: string; reports: Omit<Report, 'group'>[] };
type Category = { name: string; icon: LucideIcon; tone: string };

const categories: Category[] = [
    { name: 'Management', icon: BarChart3, tone: 'blue' },
    { name: 'Operations', icon: Activity, tone: 'cyan' },
    { name: 'Delivery', icon: FolderKanban, tone: 'purple' },
    { name: 'CRM', icon: Target, tone: 'teal' },
    { name: 'HR', icon: Users, tone: 'green' },
];

const categoryStyles: Record<string, { icon: string; badge: string; accent: string; selected: string }> = {
    blue: {
        icon: 'border-blue-100 bg-blue-50 text-blue-700 group-hover:bg-blue-600 group-hover:text-white',
        badge: 'bg-blue-50 text-blue-700 ring-blue-100',
        accent: 'bg-blue-600',
        selected: 'border-blue-300 bg-blue-50/70 ring-2 ring-blue-100',
    },
    cyan: {
        icon: 'border-cyan-100 bg-cyan-50 text-cyan-700 group-hover:bg-cyan-600 group-hover:text-white',
        badge: 'bg-cyan-50 text-cyan-800 ring-cyan-100',
        accent: 'bg-cyan-500',
        selected: 'border-cyan-300 bg-cyan-50/70 ring-2 ring-cyan-100',
    },
    purple: {
        icon: 'border-purple-100 bg-purple-50 text-purple-700 group-hover:bg-purple-600 group-hover:text-white',
        badge: 'bg-purple-50 text-purple-700 ring-purple-100',
        accent: 'bg-purple-600',
        selected: 'border-purple-300 bg-purple-50/70 ring-2 ring-purple-100',
    },
    teal: {
        icon: 'border-teal-100 bg-teal-50 text-teal-700 group-hover:bg-teal-600 group-hover:text-white',
        badge: 'bg-teal-50 text-teal-700 ring-teal-100',
        accent: 'bg-teal-600',
        selected: 'border-teal-300 bg-teal-50/70 ring-2 ring-teal-100',
    },
    green: {
        icon: 'border-emerald-100 bg-emerald-50 text-emerald-700 group-hover:bg-emerald-600 group-hover:text-white',
        badge: 'bg-emerald-50 text-emerald-700 ring-emerald-100',
        accent: 'bg-emerald-600',
        selected: 'border-emerald-300 bg-emerald-50/70 ring-2 ring-emerald-100',
    },
};

const fallbackStyle = categoryStyles.blue;
const fieldClass =
    'h-10 rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-800 shadow-sm outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-100';

export default function ReportsIndex({ groups }: { groups: Group[] }) {
    const [selectedGroup, setSelectedGroup] = useState(() => {
        if (typeof window !== 'undefined') {
            const params = new URLSearchParams(window.location.search);
            return params.get('group') || params.get('category') || '';
        }
        return '';
    });
    const [search, setSearch] = useState('');
    const [sortOrder, setSortOrder] = useState<'asc' | 'desc'>('asc');
    const [refreshing, setRefreshing] = useState(false);

    const allReports = useMemo(
        () => groups.flatMap(({ name, reports }) => reports.map((report) => ({ ...report, group: name }))),
        [groups],
    );
    const totalReports = allReports.length;
    const counts = useMemo(
        () => new Map(groups.map(({ name, reports }) => [name, reports.length])),
        [groups],
    );
    const filteredReports = useMemo(() => {
        const query = search.trim().toLocaleLowerCase();

        return allReports
            .filter((report) => {
                const matchesGroup = selectedGroup === '' || report.group === selectedGroup;
                const matchesSearch =
                    query === '' ||
                    report.title.toLocaleLowerCase().includes(query) ||
                    report.description.toLocaleLowerCase().includes(query);

                return matchesGroup && matchesSearch;
            })
            .sort((a, b) => {
                const comparison = a.title.localeCompare(b.title);
                return sortOrder === 'asc' ? comparison : -comparison;
            });
    }, [allReports, search, selectedGroup, sortOrder]);

    const stats = [
        { name: 'All Reports', value: totalReports, group: '', icon: FileText, tone: 'blue' },
        ...categories.map((category) => ({
            ...category,
            value: counts.get(category.name) ?? 0,
            group: category.name,
        })),
    ];

    const clearFilters = () => {
        setSelectedGroup('');
        setSearch('');
        setSortOrder('asc');
    };

    return (
        <>
            <Head title="Reports Center" />
            <PageHeader
                variant="hero"
                title="Reports Center"
                description="Access, explore, and analyze organizational reports in one place."
                breadcrumbs={[
                    { label: 'Home', href: '/dashboard' },
                    { label: 'Reports', href: '/reports' },
                    { label: 'All Reports' },
                ]}
                actions={
                    <button
                        type="button"
                        onClick={() =>
                            router.reload({
                                only: ['groups'],
                                onStart: () => setRefreshing(true),
                                onFinish: () => setRefreshing(false),
                            })
                        }
                        disabled={refreshing}
                        className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 disabled:cursor-wait disabled:opacity-70"
                    >
                        <RefreshCw className={`size-4 ${refreshing ? 'animate-spin' : ''}`} aria-hidden />
                        Refresh
                    </button>
                }
            />

            {totalReports === 0 ? (
                <EmptyState
                    icon={FileText}
                    title="No reports available"
                    description="No reports are currently available to your account. Report access is managed by your role."
                />
            ) : (
                <>
                    <section aria-label="Report totals" className="mb-6 grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
                        {stats.map((stat) => {
                            const Icon = stat.icon;
                            const style = categoryStyles[stat.tone] ?? fallbackStyle;
                            const active = selectedGroup === stat.group;

                            return (
                                <button
                                    key={stat.name}
                                    type="button"
                                    aria-pressed={active}
                                    onClick={() => setSelectedGroup(stat.group)}
                                    className={`group relative min-w-0 overflow-hidden rounded-2xl border bg-white p-4 text-left shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-md ${active ? style.selected : 'border-slate-200 hover:border-slate-300'}`}
                                >
                                    <span className={`absolute inset-x-0 top-0 h-0.5 ${style.accent}`} aria-hidden />
                                    <span className="flex items-center justify-between gap-2">
                                        <span className="truncate text-xs font-semibold text-slate-500">{stat.name}</span>
                                        <span className={`grid size-8 shrink-0 place-items-center rounded-lg border ${style.icon}`}>
                                            <Icon className="size-4" aria-hidden />
                                        </span>
                                    </span>
                                    <span className="mt-3 block text-2xl leading-none font-bold tracking-tight text-slate-900 tabular-nums">
                                        {stat.value}
                                    </span>
                                    <span className="mt-2 block text-[11px] font-medium text-slate-500">
                                        {active ? 'Showing reports' : 'View reports'}
                                    </span>
                                </button>
                            );
                        })}
                    </section>

                    <section className="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                            <h2 className="text-sm font-bold text-slate-900">Browse by category</h2>
                            <span className="text-xs text-slate-500">
                                {filteredReports.length} of {totalReports} reports
                            </span>
                        </div>
                        <nav aria-label="Report categories" className="-mx-1 flex gap-1 overflow-x-auto px-1 pb-1">
                            <CategoryTab
                                label="All Reports"
                                count={totalReports}
                                active={selectedGroup === ''}
                                onClick={() => setSelectedGroup('')}
                            />
                            {categories.map((category) => (
                                <CategoryTab
                                    key={category.name}
                                    label={category.name}
                                    count={counts.get(category.name) ?? 0}
                                    active={selectedGroup === category.name}
                                    onClick={() => setSelectedGroup(category.name)}
                                />
                            ))}
                        </nav>

                        <div className="mt-4 grid gap-3 border-t border-slate-100 pt-4 md:grid-cols-[minmax(240px,1fr)_190px_150px_auto]">
                            <label className="relative block">
                                <span className="sr-only">Search reports</span>
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" aria-hidden />
                                <input
                                    type="search"
                                    value={search}
                                    onChange={(event) => setSearch(event.target.value)}
                                    placeholder="Search reports by name or description"
                                    className={`${fieldClass} w-full pl-9`}
                                />
                            </label>

                            <label className="flex items-center gap-2">
                                <span className="shrink-0 text-xs font-semibold text-slate-500">Category</span>
                                <select
                                    value={selectedGroup}
                                    onChange={(event) => setSelectedGroup(event.target.value)}
                                    className={`${fieldClass} min-w-0 flex-1`}
                                >
                                    <option value="">All categories</option>
                                    {categories.map((category) => (
                                        <option key={category.name} value={category.name}>
                                            {category.name} ({counts.get(category.name) ?? 0})
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label className="flex items-center gap-2">
                                <span className="shrink-0 text-xs font-semibold text-slate-500">Sort</span>
                                <select
                                    value={sortOrder}
                                    onChange={(event) => setSortOrder(event.target.value as 'asc' | 'desc')}
                                    className={`${fieldClass} min-w-0 flex-1`}
                                >
                                    <option value="asc">A to Z</option>
                                    <option value="desc">Z to A</option>
                                </select>
                            </label>

                            <button
                                type="button"
                                onClick={clearFilters}
                                disabled={selectedGroup === '' && search === '' && sortOrder === 'asc'}
                                className="h-10 rounded-xl px-3 text-sm font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Clear filters
                            </button>
                        </div>
                    </section>

                    <section aria-label="Available reports">
                        {filteredReports.length === 0 ? (
                            <EmptyState
                                icon={Search}
                                title={search.trim() ? 'No matching reports' : `No ${selectedGroup} reports`}
                                description={
                                    search.trim()
                                        ? 'Try another search term or clear your filters to see all available reports.'
                                        : 'There are no reports in this category available to your account.'
                                }
                            >
                                <button
                                    type="button"
                                    onClick={clearFilters}
                                    className="text-sm font-semibold text-blue-700 hover:text-blue-800 hover:underline"
                                >
                                    Clear filters
                                </button>
                            </EmptyState>
                        ) : (
                            <div
                                id="report-list"
                                className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
                                aria-live="polite"
                            >
                                {filteredReports.map((report) => {
                                    const category = categories.find((item) => item.name === report.group);
                                    const Icon = category?.icon ?? FileText;
                                    const style = categoryStyles[category?.tone ?? 'blue'] ?? fallbackStyle;

                                    return (
                                        <Link
                                            key={report.key}
                                            href={`/reports/${report.key}`}
                                            className="group relative flex min-h-56 flex-col overflow-hidden rounded-2xl border border-border bg-card p-5 shadow-xs transition duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-none"
                                        >
                                            <span className={`absolute inset-x-0 top-0 h-1 ${style.accent}`} aria-hidden="true" />
                                            <div className="flex items-start justify-between gap-3">
                                                <span className={`grid size-11 shrink-0 place-items-center rounded-xl border transition-colors ${style.icon}`}>
                                                    <Icon className="size-5" aria-hidden />
                                                </span>
                                                <span className={`rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ring-inset ${style.badge}`}>
                                                    {report.group}
                                                </span>
                                            </div>
                                            <h3 className="mt-4 text-base leading-snug font-bold text-foreground transition-colors group-hover:text-primary">
                                                {report.title}
                                            </h3>
                                            <p className="mt-2 line-clamp-3 flex-1 text-sm leading-relaxed text-muted-foreground">
                                                {report.description}
                                            </p>
                                            <span className="mt-5 flex items-center justify-between border-t border-border/60 pt-3 text-sm font-semibold text-primary">
                                                <span>Open report</span>
                                                <span className="flex items-center gap-1">
                                                    <ArrowUpRight className="size-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5" aria-hidden />
                                                    <span className="sr-only">{report.title}</span>
                                                </span>
                                            </span>
                                        </Link>
                                    );
                                })}
                            </div>
                        )}
                    </section>
                </>
            )}
        </>
    );
}

function CategoryTab({
    label,
    count,
    active,
    onClick,
}: {
    label: string;
    count: number;
    active: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            aria-pressed={active}
            onClick={onClick}
            className={`inline-flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold transition-colors ${
                active ? 'bg-blue-50 text-blue-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'
            }`}
        >
            {label}
            <span className={`rounded-full px-1.5 py-0.5 text-[10px] tabular-nums ${active ? 'bg-white text-blue-700' : 'bg-slate-100 text-slate-500'}`}>
                {count}
            </span>
            {active && <ArrowRight className="size-3.5" aria-hidden />}
        </button>
    );
}

ReportsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
