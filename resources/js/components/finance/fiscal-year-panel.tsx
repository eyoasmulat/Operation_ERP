import { useState } from 'react';
import { ChevronDown, ChevronRight, Lock, LockOpen, Pencil, ReceiptText, Wallet } from 'lucide-react';
import { formatFinanceDate, useCalendarMode } from '../../lib/ethiopian-calendar';
import { Badge } from '../shadcn/badge';

export type FiscalPeriodItem = {
    id: number;
    name: string;
    fiscal_year: number;
    starts_on: string;
    ends_on: string;
    status: string;
    status_label: string;
    is_closed: boolean;
    closed_info: string | null;
};

export type FiscalYearItem = {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
    status: string;
    status_label: string;
    is_closed: boolean;
    closed_info: string | null;
    budgets_count: number;
    open_periods_count: number;
    total_periods_count: number;
    periods: FiscalPeriodItem[];
};

type FiscalYearPanelProps = {
    year: FiscalYearItem;
    periods: FiscalPeriodItem[];
    canManage: boolean;
    collapsible?: boolean;
    defaultExpanded?: boolean;
    onOpenBudgets: (year: FiscalYearItem) => void;
    onCloseYear: (year: FiscalYearItem) => void;
    onReopenYear: (year: FiscalYearItem) => void;
    onEditPeriod: (period: FiscalPeriodItem) => void;
    onClosePeriod: (period: FiscalPeriodItem) => void;
    onReopenPeriod: (period: FiscalPeriodItem) => void;
    onOpenTaxSummary: (period: FiscalPeriodItem) => void;
};

export default function FiscalYearPanel({
    year,
    periods,
    canManage,
    collapsible = false,
    defaultExpanded = true,
    onOpenBudgets,
    onCloseYear,
    onReopenYear,
    onEditPeriod,
    onClosePeriod,
    onReopenPeriod,
    onOpenTaxSummary,
}: FiscalYearPanelProps) {
    const [calendarMode] = useCalendarMode();
    const [expanded, setExpanded] = useState(defaultExpanded);
    const isExpanded = !collapsible || expanded;

    return (
        <div className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 bg-muted/20 px-4 py-3">
                <div className="flex items-center gap-2.5">
                    {collapsible && (
                        <button
                            type="button"
                            onClick={() => setExpanded((prev) => !prev)}
                            aria-label={isExpanded ? `Collapse ${year.name}` : `Expand ${year.name}`}
                            className="inline-grid size-7 place-items-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        >
                            {isExpanded ? <ChevronDown className="size-4" /> : <ChevronRight className="size-4" />}
                        </button>
                    )}

                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="text-sm font-bold text-foreground">{year.name}</span>
                            <Badge variant={year.is_closed ? 'secondary' : 'default'}>
                                {year.is_closed ? (
                                    <span className="inline-flex items-center gap-1">
                                        <Lock className="size-3" /> Closed
                                    </span>
                                ) : (
                                    'Open'
                                )}
                            </Badge>
                            <span className="font-mono text-xs text-muted-foreground">
                                {formatFinanceDate(year.starts_on, calendarMode)} → {formatFinanceDate(year.ends_on, calendarMode)}
                            </span>
                        </div>
                        <div className="mt-0.5 text-[11px] text-muted-foreground">
                            {year.open_periods_count} of {year.total_periods_count} period(s) open
                            {' · '}
                            {year.budgets_count} cost center budget(s) set
                            {year.closed_info ? ` · Closed by ${year.closed_info}` : ''}
                        </div>
                    </div>
                </div>

                <div className="flex items-center gap-1.5">
                    <button
                        type="button"
                        title="Annual budgets"
                        aria-label={`Annual budgets for ${year.name}`}
                        onClick={() => onOpenBudgets(year)}
                        className="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-[#0057C6] shadow-xs transition-colors hover:border-[#C8DCF8] hover:bg-[#E8F1FF]"
                    >
                        <Wallet className="size-4" />
                    </button>

                    {canManage && !year.is_closed && (
                        <button
                            type="button"
                            title="Close fiscal year"
                            aria-label={`Close ${year.name}`}
                            onClick={() => onCloseYear(year)}
                            className="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-rose-50 hover:text-rose-600"
                        >
                            <Lock className="size-4" />
                        </button>
                    )}

                    {canManage && year.is_closed && (
                        <button
                            type="button"
                            title="Reopen fiscal year"
                            aria-label={`Reopen ${year.name}`}
                            onClick={() => onReopenYear(year)}
                            className="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-emerald-50 hover:text-emerald-600"
                        >
                            <LockOpen className="size-4" />
                        </button>
                    )}
                </div>
            </div>

            {isExpanded && (
                <div className="overflow-x-auto">
                    {periods.length === 0 ? (
                        <p className="px-4 py-6 text-center text-xs text-muted-foreground">
                            No periods match the current filter in {year.name}.
                        </p>
                    ) : (
                        <table className="w-full text-left text-xs">
                            <thead className="border-b border-border bg-muted/30 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-2">Period</th>
                                    <th className="px-4 py-2">Date Range</th>
                                    <th className="px-4 py-2">Status</th>
                                    <th className="px-4 py-2">Closed By</th>
                                    <th className="w-28 px-4 py-2 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border bg-card">
                                {periods.map((period) => (
                                    <tr key={period.id} className="hover:bg-muted/20">
                                        <td className="px-4 py-2.5 font-semibold text-foreground">{period.name}</td>
                                        <td className="px-4 py-2.5 font-mono text-muted-foreground">
                                            {formatFinanceDate(period.starts_on, calendarMode)} → {formatFinanceDate(period.ends_on, calendarMode)}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            <span
                                                className={`inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold ${
                                                    period.is_closed
                                                        ? 'bg-muted text-muted-foreground'
                                                        : 'bg-emerald-50 text-emerald-700'
                                                }`}
                                            >
                                                <span className="size-1.5 rounded-full bg-current" />
                                                {period.status_label}
                                            </span>
                                        </td>
                                        <td className="px-4 py-2.5 text-muted-foreground">{period.closed_info ?? '—'}</td>
                                        <td className="px-4 py-2.5 text-right">
                                            <div className="inline-flex items-center justify-end gap-1">
                                                <button
                                                    type="button"
                                                    title="VAT & WHT Summary"
                                                    aria-label={`VAT and WHT summary for ${period.name}`}
                                                    onClick={() => onOpenTaxSummary(period)}
                                                    className="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-[#0057C6] shadow-xs transition-colors hover:border-[#C8DCF8] hover:bg-[#E8F1FF]"
                                                >
                                                    <ReceiptText className="size-3.5" />
                                                </button>
                                                {canManage &&
                                                    (!period.is_closed ? (
                                                        <>
                                                            <button
                                                                type="button"
                                                                title="Edit period"
                                                                aria-label={`Edit ${period.name}`}
                                                                onClick={() => onEditPeriod(period)}
                                                                className="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-secondary hover:text-primary"
                                                            >
                                                                <Pencil className="size-3.5" />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                title="Review & Close period"
                                                                aria-label={`Close ${period.name}`}
                                                                onClick={() => onClosePeriod(period)}
                                                                className="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-rose-50 hover:text-rose-600"
                                                            >
                                                                <Lock className="size-3.5" />
                                                            </button>
                                                        </>
                                                    ) : (
                                                        <button
                                                            type="button"
                                                            title="Reopen period"
                                                            aria-label={`Reopen ${period.name}`}
                                                            onClick={() => onReopenPeriod(period)}
                                                            className="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-emerald-50 hover:text-emerald-600"
                                                        >
                                                            <LockOpen className="size-3.5" />
                                                        </button>
                                                    ))}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>
            )}
        </div>
    );
}
