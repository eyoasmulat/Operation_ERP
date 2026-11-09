import { Head, Link, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, Building2, CheckCircle2, Clock, GraduationCap, Plus, ShieldCheck, Ticket } from 'lucide-react';
import { type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import ButtonLink from '../../../components/ui/button-link';
import AppLayout from '../../../layouts/app-layout';

type StageStat = { key: string; label: string; count: number; percent: number };
type StatusStat = { key: string; label: string; count: number };
type TypeStat = { id: number; label: string; color: string; count: number };
type SourceStat = { id: number; label: string; count: number };
type TrendRow = { month: string; count: number };
type OverdueSchool = {
    id: number;
    number: string;
    code: string | null;
    name: string;
    onboarding_stage: string;
    stage_label: string;
    overdue_stage_label: string;
    overdue_items_count: number;
    earliest_due_date: string | null;
    sales_owner: string | null;
    implementation_owner: string | null;
};

type Props = {
    kpis: {
        total_schools: number;
        active_go_live: number;
        in_onboarding: number;
        kyc_received: number;
        kyc_sent: number;
        overdue_stages: number;
        open_tickets: number;
        total_students: number;
    };
    schoolsByStage: StageStat[];
    schoolsByStatus: StatusStat[];
    schoolsByType: TypeStat[];
    schoolsByLeadSource: SourceStat[];
    goLiveTrend: TrendRow[];
    overdueSchools: OverdueSchool[];
};

export default function SchoolsDashboard() {
    const {
        kpis,
        schoolsByStage = [],
        schoolsByStatus = [],
        schoolsByType = [],
        schoolsByLeadSource = [],
        goLiveTrend = [],
        overdueSchools = [],
    } = usePage<Props>().props;

    const maxStageCount = Math.max(1, ...schoolsByStage.map((s) => s.count));

    return (
        <>
            <Head title="Schools Executive Dashboard · CRM" />
            <PageHeader
                variant="hero"
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/leads' },
                    { label: 'Schools', href: '/crm/schools' },
                    { label: 'Executive Dashboard' },
                ]}
                title="School Onboarding & Implementation Dashboard"
                description="Real-time visibility across the 8-stage school implementation funnel, KYC verification queue, student enrollment rollups, and stuck/overdue onboarding tasks."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <ButtonLink href="/crm/schools" variant="outline">
                            All Schools
                        </ButtonLink>
                        <ButtonLink href="/crm/schools/kyc" variant="outline">
                            KYC Queue
                        </ButtonLink>
                        <ButtonLink href="/crm/schools/create">
                            <Plus className="size-4" />
                            New School
                        </ButtonLink>
                    </div>
                }
            />
            <ModuleSubnav module="schools" className="flex lg:flex" />
            <FlashMessage />

            <div className="space-y-6">
                {/* Executive KPI Strip */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    <div className="rounded-2xl border border-border bg-card p-5 shadow-2xs">
                        <div className="flex items-center justify-between text-xs font-bold tracking-wider text-muted-foreground uppercase">
                            <span>Total Schools</span>
                            <Building2 className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-foreground">{kpis.total_schools}</div>
                        <div className="mt-1 text-xs text-muted-foreground">
                            {kpis.total_students.toLocaleString()} enrolled students
                        </div>
                    </div>

                    <div className="rounded-2xl border border-border bg-card p-5 shadow-2xs">
                        <div className="flex items-center justify-between text-xs font-bold tracking-wider text-muted-foreground uppercase">
                            <span>Active / Go-Live</span>
                            <CheckCircle2 className="size-4 text-emerald-600" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-emerald-700">{kpis.active_go_live}</div>
                        <div className="mt-1 text-xs text-muted-foreground">Completed 8-stage onboarding</div>
                    </div>

                    <div className="rounded-2xl border border-border bg-card p-5 shadow-2xs">
                        <div className="flex items-center justify-between text-xs font-bold tracking-wider text-muted-foreground uppercase">
                            <span>In Onboarding</span>
                            <Clock className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-primary">{kpis.in_onboarding}</div>
                        <div className="mt-1 text-xs text-muted-foreground">Active implementation pipeline</div>
                    </div>

                    <div className="rounded-2xl border border-border bg-card p-5 shadow-2xs">
                        <div className="flex items-center justify-between text-xs font-bold tracking-wider text-muted-foreground uppercase">
                            <span>KYC Received</span>
                            <ShieldCheck className="size-4 text-amber-600" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-amber-700">{kpis.kyc_received}</div>
                        <div className="mt-1 text-xs text-muted-foreground">{kpis.kyc_sent} awaiting school submission</div>
                    </div>

                    <div className="rounded-2xl border border-border bg-card p-5 shadow-2xs">
                        <div className="flex items-center justify-between text-xs font-bold tracking-wider text-muted-foreground uppercase">
                            <span>Stuck / Overdue</span>
                            <AlertTriangle className="size-4 text-red-600" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-red-600">{kpis.overdue_stages}</div>
                        <div className="mt-1 text-xs text-muted-foreground">Past checklist due date</div>
                    </div>

                    <div className="rounded-2xl border border-border bg-card p-5 shadow-2xs">
                        <div className="flex items-center justify-between text-xs font-bold tracking-wider text-muted-foreground uppercase">
                            <span>Open Tickets</span>
                            <Ticket className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-foreground">{kpis.open_tickets}</div>
                        <div className="mt-1 text-xs text-muted-foreground">School support issues</div>
                    </div>
                </div>

                {/* Main Grid: 8-Stage Onboarding Funnel + Overdue Alert Panel */}
                <div className="grid gap-6 lg:grid-cols-[1.2fr_1fr]">
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-bold text-foreground">8-Stage Onboarding Funnel</h2>
                                <p className="text-xs text-muted-foreground">Distribution of schools across each implementation stage</p>
                            </div>
                            <Link href="/crm/schools" className="text-xs font-semibold text-primary hover:underline">
                                View All &rarr;
                            </Link>
                        </header>
                        <div className="space-y-3.5 p-5">
                            {schoolsByStage.map((stage, idx) => {
                                const widthPct = Math.max(4, Math.round((stage.count / maxStageCount) * 100));

                                return (
                                    <div key={stage.key} className="space-y-1">
                                        <div className="flex items-center justify-between text-xs">
                                            <Link
                                                href={`/crm/schools?onboarding_stage=${stage.key}`}
                                                className="font-semibold text-foreground hover:text-primary"
                                            >
                                                <span className="mr-2 inline-flex size-5 items-center justify-center rounded-full bg-secondary font-mono text-[11px] font-bold text-primary">
                                                    {idx + 1}
                                                </span>
                                                {stage.label}
                                            </Link>
                                            <span className="font-mono font-bold text-foreground">
                                                {stage.count} <span className="text-muted-foreground">({stage.percent}%)</span>
                                            </span>
                                        </div>
                                        <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                                            <div
                                                className={`h-full rounded-full transition-all ${
                                                    stage.key === 'go_live' ? 'bg-emerald-600' : 'bg-primary'
                                                }`}
                                                style={{ width: `${stage.count === 0 ? 0 : widthPct}%` }}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </section>

                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-bold text-foreground">Stuck / Overdue Stages Alert</h2>
                                <p className="text-xs text-muted-foreground">Schools with overdue onboarding checklist tasks</p>
                            </div>
                            <Link href="/crm/schools?overdue_only=1" className="text-xs font-semibold text-red-600 hover:underline">
                                Filter Overdue &rarr;
                            </Link>
                        </header>
                        <div className="divide-y divide-border p-5">
                            {overdueSchools.length === 0 ? (
                                <div className="py-8 text-center">
                                    <CheckCircle2 className="mx-auto size-8 text-emerald-600" />
                                    <p className="mt-2 text-sm font-semibold text-foreground">All onboarding stages are on schedule</p>
                                    <p className="text-xs text-muted-foreground">No schools currently have overdue checklist items.</p>
                                </div>
                            ) : (
                                overdueSchools.slice(0, 8).map((item) => (
                                    <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex items-center gap-2">
                                                <Link href={`/crm/schools/${item.id}`} className="font-semibold text-foreground hover:text-primary">
                                                    {item.name}
                                                </Link>
                                                <span className="font-mono text-xs text-muted-foreground">{item.number}</span>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                                <span className="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 font-semibold text-red-700">
                                                    {item.overdue_stage_label}
                                                </span>
                                                <span className="text-muted-foreground">
                                                    {item.overdue_items_count} overdue {item.overdue_items_count === 1 ? 'task' : 'tasks'}
                                                    {item.earliest_due_date ? ` · Due ${item.earliest_due_date}` : ''}
                                                </span>
                                            </div>
                                        </div>
                                        <Link
                                            href={`/crm/schools/${item.id}/checklist`}
                                            className="inline-flex h-8 items-center gap-1 rounded-lg border border-input bg-card px-3 text-xs font-semibold text-primary transition-colors hover:bg-secondary"
                                        >
                                            Open Checklist <ArrowRight className="size-3.5" />
                                        </Link>
                                    </div>
                                ))
                            )}
                        </div>
                    </section>
                </div>

                {/* Secondary Breakdown Grid: Schools by Type, Status, Lead Source, Go-Live Trend */}
                <div className="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                            <h3 className="text-xs font-bold tracking-wider text-foreground uppercase">Schools by Type</h3>
                        </header>
                        <ul className="divide-y divide-border p-4 text-sm">
                            {schoolsByType.map((row) => (
                                <li key={row.id} className="flex items-center justify-between py-2">
                                    <span className="flex items-center gap-2 font-medium text-foreground">
                                        <GraduationCap className="size-4 text-primary" />
                                        {row.label}
                                    </span>
                                    <span className="font-mono font-bold text-foreground">{row.count}</span>
                                </li>
                            ))}
                        </ul>
                    </section>

                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                            <h3 className="text-xs font-bold tracking-wider text-foreground uppercase">Schools by Status</h3>
                        </header>
                        <ul className="divide-y divide-border p-4 text-sm">
                            {schoolsByStatus.map((row) => (
                                <li key={row.key} className="flex items-center justify-between py-2">
                                    <span className="font-medium text-foreground">{row.label}</span>
                                    <span className="font-mono font-bold text-foreground">{row.count}</span>
                                </li>
                            ))}
                        </ul>
                    </section>

                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                            <h3 className="text-xs font-bold tracking-wider text-foreground uppercase">Schools by Lead Source</h3>
                        </header>
                        <ul className="divide-y divide-border p-4 text-sm">
                            {schoolsByLeadSource.length === 0 ? (
                                <li className="py-4 text-xs text-muted-foreground">No lead source attribution recorded yet.</li>
                            ) : (
                                schoolsByLeadSource.map((row) => (
                                    <li key={row.id} className="flex items-center justify-between py-2">
                                        <span className="font-medium text-foreground">{row.label}</span>
                                        <span className="font-mono font-bold text-foreground">{row.count}</span>
                                    </li>
                                ))
                            )}
                        </ul>
                    </section>

                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                            <h3 className="text-xs font-bold tracking-wider text-foreground uppercase">Go-Live Trend (6 Months)</h3>
                        </header>
                        <ul className="divide-y divide-border p-4 text-sm">
                            {goLiveTrend.map((row) => (
                                <li key={row.month} className="flex items-center justify-between py-2">
                                    <span className="font-medium text-muted-foreground">{row.month}</span>
                                    <span className="font-mono font-bold text-emerald-700">{row.count} Go-Live</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                </div>
            </div>
        </>
    );
}

SchoolsDashboard.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
