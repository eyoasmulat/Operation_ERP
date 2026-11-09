import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowRight,
    Building2,
    CheckCircle2,
    Clock,
    GraduationCap,
    Plus,
    ShieldCheck,
    Ticket,
} from 'lucide-react';
import { type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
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
            <Head title="Schools Overview · CRM" />
            <PageHeader
                variant="hero"
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/leads' },
                    { label: 'Schools', href: '/crm/schools' },
                    { label: 'Overview' },
                ]}
                title="School Implementation & Operations Overview"
                description="Executive visibility across the 8-stage onboarding funnel, KYC verification queue, student enrollment capacity, and operational blockers."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <ButtonLink href="/crm/schools" variant="outline">
                            School Directory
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
            <FlashMessage />

            <div className="space-y-6">
                {/* Executive Operational KPI Cards (Strict AIT Brand Palette) */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    {/* Card 1: Registered Schools */}
                    <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center justify-between text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                            <span>Registered Schools</span>
                            <Building2 className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-foreground">
                            {kpis.total_schools}
                        </div>
                        <div className="mt-1 text-xs text-muted-foreground">
                            {kpis.total_students.toLocaleString()} enrolled students
                        </div>
                    </div>

                    {/* Card 2: In Onboarding */}
                    <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center justify-between text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                            <span>In Onboarding</span>
                            <Clock className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-primary">
                            {kpis.in_onboarding}
                        </div>
                        <div className="mt-1 text-xs text-muted-foreground">
                            Active implementation pipeline
                        </div>
                    </div>

                    {/* Card 3: Live & Operational */}
                    <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center justify-between text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                            <span>Live & Operational</span>
                            <CheckCircle2 className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-foreground">
                            {kpis.active_go_live}
                        </div>
                        <div className="mt-1 text-xs text-muted-foreground">
                            Completed 8-stage onboarding
                        </div>
                    </div>

                    {/* Card 4: KYC Verification Queue */}
                    <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center justify-between text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                            <span>KYC Received</span>
                            <ShieldCheck className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-foreground">
                            {kpis.kyc_received}
                        </div>
                        <div className="mt-1 text-xs text-muted-foreground">
                            {kpis.kyc_sent} awaiting submission
                        </div>
                    </div>

                    {/* Card 5: Needs Attention (Overdue) */}
                    <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center justify-between text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                            <span>Needs Attention</span>
                            <AlertCircle className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-foreground">
                            {kpis.overdue_stages}
                        </div>
                        <div className="mt-1 text-xs text-muted-foreground">
                            Past checklist deadline
                        </div>
                    </div>

                    {/* Card 6: Open Tickets */}
                    <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center justify-between text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                            <span>Open Tickets</span>
                            <Ticket className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 font-mono text-2xl font-black text-foreground">
                            {kpis.open_tickets}
                        </div>
                        <div className="mt-1 text-xs text-muted-foreground">
                            Active support issues
                        </div>
                    </div>
                </div>

                {/* Primary Funnel & Overdue Actions Grid */}
                <div className="grid gap-6 lg:grid-cols-[1.25fr_1fr]">
                    {/* 8-Stage Onboarding Funnel */}
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-bold text-foreground">8-Stage Onboarding Pipeline</h2>
                                <p className="text-xs text-muted-foreground">
                                    Click any stage to view matching schools in the directory
                                </p>
                            </div>
                            <Link href="/crm/schools" className="text-xs font-semibold text-primary hover:underline">
                                View Directory &rarr;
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
                                                className="group inline-flex items-center font-semibold text-foreground hover:text-primary"
                                            >
                                                <span className="mr-2 inline-flex size-5 items-center justify-center rounded-full bg-primary/10 font-mono text-[11px] font-bold text-primary group-hover:bg-primary group-hover:text-primary-foreground">
                                                    {idx + 1}
                                                </span>
                                                <span>{stage.label}</span>
                                            </Link>
                                            <span className="font-mono text-xs font-bold text-foreground">
                                                {stage.count}{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    ({stage.percent}%)
                                                </span>
                                            </span>
                                        </div>
                                        <div className="h-2 w-full overflow-hidden rounded-full bg-muted/60">
                                            <div
                                                className="h-full rounded-full bg-primary transition-all duration-300"
                                                style={{ width: `${stage.count === 0 ? 0 : widthPct}%` }}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </section>

                    {/* Schools Requiring Attention (Overdue Tasks) */}
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-bold text-foreground">Schools Requiring Attention</h2>
                                <p className="text-xs text-muted-foreground">
                                    Schools with overdue onboarding checklist tasks
                                </p>
                            </div>
                            <Link
                                href="/crm/schools?overdue_only=1"
                                className="text-xs font-semibold text-primary hover:underline"
                            >
                                Filter Directory &rarr;
                            </Link>
                        </header>
                        <div className="divide-y divide-border p-5">
                            {overdueSchools.length === 0 ? (
                                <div className="py-10 text-center">
                                    <CheckCircle2 className="mx-auto size-8 text-primary" />
                                    <p className="mt-2 text-sm font-semibold text-foreground">
                                        All onboarding stages are on schedule
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        No schools currently have overdue checklist items.
                                    </p>
                                </div>
                            ) : (
                                overdueSchools.slice(0, 6).map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex items-center gap-2">
                                                <Link
                                                    href={`/crm/schools/${item.id}`}
                                                    className="font-semibold text-foreground hover:text-primary"
                                                >
                                                    {item.name}
                                                </Link>
                                                <span className="font-mono text-xs text-muted-foreground">
                                                    {item.number}
                                                </span>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                                <span className="inline-flex items-center rounded-full border border-primary/25 bg-primary/10 px-2 py-0.5 font-semibold text-primary">
                                                    {item.overdue_stage_label}
                                                </span>
                                                <span className="text-muted-foreground">
                                                    {item.overdue_items_count}{' '}
                                                    {item.overdue_items_count === 1 ? 'task overdue' : 'tasks overdue'}
                                                    {item.earliest_due_date ? ` · Due ${item.earliest_due_date}` : ''}
                                                </span>
                                            </div>
                                        </div>
                                        <Link
                                            href={`/crm/schools/${item.id}/checklist`}
                                            className="inline-flex h-8 items-center gap-1 rounded-lg border border-input bg-card px-2.5 text-xs font-semibold text-primary transition-colors hover:bg-muted"
                                        >
                                            Checklist <ArrowRight className="size-3.5" />
                                        </Link>
                                    </div>
                                ))
                            )}
                        </div>
                    </section>
                </div>

                {/* Operational Rollups Grid */}
                <div className="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                    {/* Schools by Type */}
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                            <h3 className="text-xs font-bold tracking-wider text-muted-foreground uppercase">
                                Schools by Type
                            </h3>
                        </header>
                        <ul className="divide-y divide-border p-4 text-xs">
                            {schoolsByType.map((row) => (
                                <li key={row.id} className="flex items-center justify-between py-2">
                                    <span className="flex items-center gap-2 font-medium text-foreground">
                                        <GraduationCap className="size-3.5 text-primary" />
                                        {row.label}
                                    </span>
                                    <span className="font-mono font-bold text-foreground">{row.count}</span>
                                </li>
                            ))}
                        </ul>
                    </section>

                    {/* Schools by Status */}
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                            <h3 className="text-xs font-bold tracking-wider text-muted-foreground uppercase">
                                Schools by Status
                            </h3>
                        </header>
                        <ul className="divide-y divide-border p-4 text-xs">
                            {schoolsByStatus.map((row) => (
                                <li key={row.key} className="flex items-center justify-between py-2">
                                    <span className="font-medium text-foreground">{row.label}</span>
                                    <span className="font-mono font-bold text-foreground">{row.count}</span>
                                </li>
                            ))}
                        </ul>
                    </section>

                    {/* Schools by Lead Source */}
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                            <h3 className="text-xs font-bold tracking-wider text-muted-foreground uppercase">
                                Schools by Lead Source
                            </h3>
                        </header>
                        <ul className="divide-y divide-border p-4 text-xs">
                            {schoolsByLeadSource.length === 0 ? (
                                <li className="py-4 text-xs text-muted-foreground">
                                    No lead source attribution recorded yet.
                                </li>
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

                    {/* Go-Live Monthly Velocity */}
                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                        <header className="border-b border-border bg-(--ait-card-header-well) px-5 py-3">
                            <h3 className="text-xs font-bold tracking-wider text-muted-foreground uppercase">
                                Go-Live Velocity (6 Mo)
                            </h3>
                        </header>
                        <ul className="divide-y divide-border p-4 text-xs">
                            {goLiveTrend.map((row) => (
                                <li key={row.month} className="flex items-center justify-between py-2">
                                    <span className="font-medium text-muted-foreground">{row.month}</span>
                                    <span className="font-mono font-bold text-foreground">
                                        {row.count} <span className="font-normal text-muted-foreground">Live</span>
                                    </span>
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
