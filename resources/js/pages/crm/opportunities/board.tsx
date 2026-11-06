import { Head, router } from '@inertiajs/react';
import { type DragEvent, type ReactNode, useEffect, useState } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import ButtonLink from '../../../components/ui/button-link';
import AppLayout from '../../../layouts/app-layout';

type BoardCard = {
    id: number;
    number: string;
    name: string;
    party: string | null;
    amount: number;
    currency: string;
    expected_close_date: string | null;
    owner: string | null;
    can_move: boolean;
};

type BoardStage = {
    id: number;
    name: string;
    win_probability: number;
    is_won: boolean;
    is_lost: boolean;
    next_ids: number[];
    total: number;
    cards: BoardCard[];
};

type PageProps = { board: BoardStage[] };

type Pending = { card: BoardCard; stage: BoardStage };

const money = (amount: number, currency: string) =>
    new Intl.NumberFormat(undefined, { style: 'currency', currency, maximumFractionDigits: 0 }).format(amount);

function totalsLabel(cards: BoardCard[]): string {
    const byCurrency = new Map<string, number>();
    cards.forEach((c) => byCurrency.set(c.currency, (byCurrency.get(c.currency) ?? 0) + c.amount));

    return [...byCurrency].map(([currency, sum]) => money(sum, currency)).join(' + ') || '—';
}

export default function OpportunitiesBoard({ board }: PageProps) {
    const [dragging, setDragging] = useState<{ card: BoardCard; from: BoardStage } | null>(null);
    const [pending, setPending] = useState<Pending | null>(null);
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | null>(null);

    const stageById = (id: number) => board.find((s) => s.id === id);

    function move(card: BoardCard, from: BoardStage, to: BoardStage, lostReason?: string) {
        if (from.id === to.id) return;

        if (!from.next_ids.includes(to.id)) {
            setError(`${card.number} can't move from ${from.name} to ${to.name}.`);

            return;
        }

        if (to.is_lost && !lostReason) {
            setPending({ card, stage: to });

            return;
        }

        setError(null);
        router.post(
            `/crm/opportunities/${card.id}/transition`,
            { pipeline_stage_id: to.id, ...(lostReason ? { lost_reason: lostReason } : {}) },
            {
                preserveScroll: true,
                onError: (errors) => setError(Object.values(errors)[0] ?? 'The move failed.'),
                onSuccess: () => {
                    setPending(null);
                    setReason('');
                },
            },
        );
    }

    function onDrop(e: DragEvent, to: BoardStage) {
        e.preventDefault();

        if (dragging) move(dragging.card, dragging.from, to);

        setDragging(null);
    }

    useEffect(() => {
        if (!pending) return;

        const close = (e: KeyboardEvent) => e.key === 'Escape' && setPending(null);
        window.addEventListener('keydown', close);

        return () => window.removeEventListener('keydown', close);
    }, [pending]);

    return (
        <>
            <Head title="Pipeline board" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM', href: '/crm/opportunities' }, { label: 'Opportunities', href: '/crm/opportunities' }, { label: 'Kanban Board' }]}
                title="Pipeline board"
                description="Drag a deal to its next stage, or use the move menu on the card."
            />
            <ModuleSubnav
                items={[
                    { label: 'All Opportunities', href: '/crm/opportunities', exact: true },
                    { label: 'Kanban Board', href: '/crm/opportunities/board' },
                    { label: 'Pipeline Stages', href: '/crm/opportunities/stages' },
                    { label: 'Closed Lost Reasons', href: '/crm/opportunities/lost-reasons' },
                    { label: 'Products Catalog', href: '/crm/products' },
                ]}
            />
            <FlashMessage />

            {error && (
                <p role="alert" className="mb-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
                    {error}
                </p>
            )}

            <div className="flex gap-4 overflow-x-auto pb-4">
                {board.map((stage) => {
                    const droppable = dragging !== null && (stage.id === dragging.from.id || dragging.from.next_ids.includes(stage.id));

                    return (
                        <section
                            key={stage.id}
                            aria-label={`${stage.name} stage`}
                            onDragOver={(e) => droppable && e.preventDefault()}
                            onDrop={(e) => onDrop(e, stage)}
                            className={`flex w-80 shrink-0 flex-col overflow-hidden rounded-2xl border bg-[#DCE7F5] shadow-xs transition-all ${
                                droppable ? 'border-[#0057C6] ring-2 ring-[#0057C6]/30' : 'border-[#C2D8F6]'
                            }`}
                        >
                            <header className="border-b border-[#D5E5FA] bg-[#EDF4FE] px-4 py-3 text-[#0A1F44]">
                                <div className="flex items-center justify-between gap-2">
                                    <h2 className="flex items-center gap-2 text-sm font-bold text-[#0A1F44]">
                                        <span
                                            className={`size-2 rounded-full ${
                                                stage.is_won ? 'bg-emerald-500 shadow-[0_0_8px_#10B981]' : stage.is_lost ? 'bg-red-500' : 'bg-[#0057C6] shadow-[0_0_8px_#0057C6]'
                                            }`}
                                            aria-hidden
                                        />
                                        {stage.name}
                                    </h2>
                                    <span className="rounded-full border border-[#BED6F7] bg-[#E2EEFD] px-2.5 py-0.5 text-xs font-bold text-[#003F94]">
                                        {stage.total}
                                    </span>
                                </div>
                                <p className="mt-1 text-xs text-[#5B6B86]">
                                    {totalsLabel(stage.cards)}
                                    {!stage.is_won && !stage.is_lost && ` · ${stage.win_probability}% likely`}
                                </p>
                            </header>

                            <ul className="flex min-h-36 flex-col gap-2.5 p-3">
                                {stage.cards.length === 0 && (
                                    <li className="rounded-xl border border-dashed border-[#C8DCF8] bg-white/50 px-2 py-6 text-center text-xs text-[#4A607F]">
                                        No deals in this stage.
                                    </li>
                                )}

                                {stage.cards.map((card) => (
                                    <li
                                        key={card.id}
                                        draggable={card.can_move}
                                        onDragStart={() => setDragging({ card, from: stage })}
                                        onDragEnd={() => setDragging(null)}
                                        className={`rounded-xl border border-[#D5DEEC] border-l-4 border-l-[#0057C6] bg-white p-3.5 shadow-xs transition-all hover:border-l-[#1E88E5] hover:shadow-md ${
                                            card.can_move ? 'cursor-grab active:cursor-grabbing' : ''
                                        }`}
                                    >
                                        <a href={`/crm/opportunities/${card.id}`} data-inertia-link className="text-sm font-bold text-[#0A1F44] transition-colors hover:text-[#0057C6]">
                                            {card.name}
                                        </a>
                                        <p className="mt-0.5 text-xs text-[#4A607F]">
                                            {card.number}
                                            {card.party && ` · ${card.party}`}
                                        </p>
                                        <p className="mt-1.5 text-sm font-black text-[#0A1F44]">{money(card.amount, card.currency)}</p>
                                        <p className="mt-0.5 text-xs text-[#4A607F]">
                                            {card.expected_close_date ? `Closes ${card.expected_close_date}` : 'No close date'}
                                            {card.owner && ` · ${card.owner}`}
                                        </p>

                                        {card.can_move && stage.next_ids.length > 0 && (
                                            <select
                                                aria-label={`Move ${card.number} to another stage`}
                                                value=""
                                                onChange={(e) => {
                                                    const to = stageById(Number(e.target.value));
                                                    if (to) move(card, stage, to);
                                                }}
                                                className="mt-2.5 w-full rounded-lg border border-[#C8DCF8] bg-white px-2.5 py-1.5 text-xs font-medium text-[#0A1F44] transition focus:border-[#0057C6] focus:outline-none focus:ring-1 focus:ring-[#0057C6]"
                                            >
                                                <option value="">Move to…</option>
                                                {stage.next_ids.map((id) => (
                                                    <option key={id} value={id}>
                                                        {stageById(id)?.name ?? `Stage ${id}`}
                                                    </option>
                                                ))}
                                            </select>
                                        )}
                                    </li>
                                ))}

                                {stage.total > stage.cards.length && (
                                    <li className="px-1 py-2 text-center text-xs text-[#4A607F]">
                                        Showing {stage.cards.length} of {stage.total}. Use the table view to see all.
                                    </li>
                                )}
                            </ul>
                        </section>
                    );
                })}
            </div>

            {pending && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
                    <div role="dialog" aria-modal="true" aria-labelledby="lost-title" className="w-full max-w-md rounded-lg bg-card p-5 shadow-xl">
                        <h2 id="lost-title" className="text-base font-semibold text-foreground">
                            Why was {pending.card.number} lost?
                        </h2>
                        <textarea
                            autoFocus
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            rows={3}
                            className="mt-3 w-full rounded border border-input p-2 text-sm"
                            placeholder="For example: chose a competitor on price"
                        />
                        <div className="mt-4 flex justify-end gap-2">
                            <button type="button" onClick={() => setPending(null)} className="rounded border border-input px-3 py-1.5 text-sm text-foreground">
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={reason.trim() === ''}
                                onClick={() => {
                                    const from = board.find((s) => s.cards.some((c) => c.id === pending.card.id));
                                    if (from) move(pending.card, from, pending.stage, reason.trim());
                                }}
                                className="rounded bg-red-600 px-3 py-1.5 text-sm font-medium text-white disabled:opacity-50"
                            >
                                Mark as lost
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}

OpportunitiesBoard.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
