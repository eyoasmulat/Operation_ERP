import { useState, useEffect, useMemo, FormEvent } from 'react';
import { router } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Building2,
    Calendar,
    CheckCircle2,
    GitMerge,
    Mail,
    Phone,
    Search,
    ShieldAlert,
    User,
    FileText,
    Activity,
    Briefcase,
    AlertCircle,
    Info,
} from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import Button from '@/components/ui/button';
import Input from '@/components/ui/input';
import Textarea from '@/components/ui/textarea';
import StatusBadge from '@/components/common/status-badge';
import type { LeadDetail, DuplicateLeadCandidate } from '@/types/crm';
import { fullName } from '@/lib/format';

type Props = {
    open: boolean;
    onClose: () => void;
    currentLead: LeadDetail;
    initialCandidates?: DuplicateLeadCandidate[];
};

function scoreToneClass(badge?: string | null): string {
    if (badge === 'hot') return 'border-red-500/20 bg-red-500/10 text-red-600';
    if (badge === 'warm') return 'border-amber-500/20 bg-amber-500/10 text-amber-600';
    return 'border-slate-500/20 bg-slate-500/10 text-slate-600';
}

function formatDate(val?: string | null): string {
    if (!val) return '—';
    const d = new Date(val);
    return Number.isNaN(d.getTime()) ? '—' : d.toLocaleDateString();
}

export default function LeadMergeModal({
    open,
    onClose,
    currentLead,
    initialCandidates = [],
}: Props) {
    const [candidates, setCandidates] = useState<DuplicateLeadCandidate[]>(initialCandidates);
    const [selectedCandidate, setSelectedCandidate] = useState<DuplicateLeadCandidate | null>(null);
    const [masterIsCurrent, setMasterIsCurrent] = useState<boolean>(true);
    const [searchQuery, setSearchQuery] = useState<string>('');
    const [isSearching, setIsSearching] = useState<boolean>(false);
    const [searchResults, setSearchResults] = useState<DuplicateLeadCandidate[]>([]);
    const [reason, setReason] = useState<string>('');
    const [isSubmitting, setIsSubmitting] = useState<boolean>(false);
    const [errorMsg, setErrorMsg] = useState<string | null>(null);

    // Sync initial candidates if they update
    useEffect(() => {
        if (initialCandidates.length > 0) {
            setCandidates(initialCandidates);
            if (!selectedCandidate) {
                setSelectedCandidate(initialCandidates[0]);
            }
        }
    }, [initialCandidates]);

    // Handle manual lead search query
    useEffect(() => {
        if (!searchQuery || searchQuery.trim().length < 2) {
            setSearchResults([]);
            return;
        }

        const timer = setTimeout(() => {
            setIsSearching(true);
            const params = new URLSearchParams({
                q: searchQuery.trim(),
                exclude_lead_id: String(currentLead.id),
            });

            fetch(`/crm/leads/check-duplicates?${params.toString()}`)
                .then((res) => res.json())
                .then((json) => {
                    setSearchResults(Array.isArray(json.duplicate_leads) ? json.duplicate_leads : []);
                })
                .catch(() => {})
                .finally(() => setIsSearching(false));
        }, 300);

        return () => clearTimeout(timer);
    }, [searchQuery, currentLead.id]);

    // Reset state when closing/opening
    useEffect(() => {
        if (open) {
            setErrorMsg(null);
            setIsSubmitting(false);
            if (candidates.length > 0 && !selectedCandidate) {
                setSelectedCandidate(candidates[0]);
            }
        }
    }, [open]);

    // Format current lead into comparable record
    const currentLeadComparable: DuplicateLeadCandidate = useMemo(() => {
        const rawStatus = typeof currentLead.status === 'string' ? currentLead.status : currentLead.status.value;
        return {
            type: 'lead',
            id: currentLead.id,
            number: currentLead.number,
            name: fullName(currentLead.first_name, currentLead.last_name) || currentLead.company_name || 'Lead',
            first_name: currentLead.first_name,
            last_name: currentLead.last_name,
            email: currentLead.email,
            phone: currentLead.phone,
            company_name: currentLead.company_name,
            title: undefined,
            status: rawStatus,
            score: currentLead.numerical_score ?? null,
            score_badge: currentLead.score_badge ?? null,
            owner_name: currentLead.owner?.name ?? null,
            assigned_to_name: currentLead.assignedTo?.name ?? currentLead.assigned_to?.name ?? null,
            activities_count: currentLead.activities?.length ?? 0,
            opportunities_count: currentLead.opportunities?.length ?? 0,
            created_at: currentLead.created_at,
            notes: currentLead.notes,
            match_reasons: ['Current Lead'],
            label: `Lead ${currentLead.number}`,
        };
    }, [currentLead]);

    const masterRecord = masterIsCurrent ? currentLeadComparable : selectedCandidate;
    const losingRecord = masterIsCurrent ? selectedCandidate : currentLeadComparable;

    function handleSelectCandidate(cand: DuplicateLeadCandidate) {
        setSelectedCandidate(cand);
        setErrorMsg(null);
    }

    function handleSwap() {
        setMasterIsCurrent((prev) => !prev);
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        if (!selectedCandidate || !masterRecord || !losingRecord) {
            setErrorMsg('Please select a duplicate lead to merge.');
            return;
        }

        setIsSubmitting(true);
        setErrorMsg(null);

        router.post(
            `/crm/leads/${masterRecord.id}/merge`,
            {
                losing_lead_id: losingRecord.id,
                reason: reason.trim() || null,
            },
            {
                onSuccess: () => {
                    setIsSubmitting(false);
                    onClose();
                },
                onError: (errors) => {
                    setIsSubmitting(false);
                    const first = Object.values(errors)[0];
                    setErrorMsg(first ? String(first) : 'Failed to merge leads. Please check requirements.');
                },
            }
        );
    }

    return (
        <Dialog open={open} onOpenChange={(val) => !val && onClose()}>
            <DialogContent className="sm:max-w-4xl max-h-[92vh] overflow-y-auto p-0 gap-0">
                <DialogHeader className="p-6 pb-4 border-b border-border bg-slate-50/50">
                    <div className="flex items-center gap-2.5">
                        <div className="size-9 rounded-lg bg-primary/10 text-primary flex items-center justify-center font-bold">
                            <GitMerge className="size-5" />
                        </div>
                        <div>
                            <DialogTitle className="text-xl font-bold text-foreground">
                                Review & Merge Duplicate Leads
                            </DialogTitle>
                            <DialogDescription className="text-xs text-muted-foreground mt-0.5">
                                Select a duplicate lead candidate, compare side-by-side evidence, and choose which record to keep.
                            </DialogDescription>
                        </div>
                    </div>
                </DialogHeader>

                <div className="p-6 space-y-6">
                    {/* Error Banner */}
                    {errorMsg && (
                        <div className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 flex items-start gap-3">
                            <AlertCircle className="size-5 text-red-500 shrink-0 mt-0.5" />
                            <div>
                                <h4 className="font-semibold">Unable to merge records</h4>
                                <p className="mt-0.5 text-xs text-red-600">{errorMsg}</p>
                            </div>
                        </div>
                    )}

                    {/* Step 1: Candidate Selection */}
                    <div>
                        <div className="flex items-center justify-between mb-2">
                            <label className="text-sm font-semibold text-foreground flex items-center gap-1.5">
                                <span>1. Select Duplicate Record to Merge</span>
                                {candidates.length > 0 && (
                                    <span className="text-xs px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 font-medium">
                                        {candidates.length} suggested
                                    </span>
                                )}
                            </label>
                        </div>

                        {/* Suggested candidate cards */}
                        {candidates.length > 0 ? (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                                {candidates.map((cand) => {
                                    const isSelected = selectedCandidate?.id === cand.id;
                                    return (
                                        <button
                                            key={cand.id}
                                            type="button"
                                            onClick={() => handleSelectCandidate(cand)}
                                            className={`text-left p-3.5 rounded-xl border transition-all cursor-pointer ${
                                                isSelected
                                                    ? 'border-primary ring-2 ring-primary/20 bg-primary/5 shadow-xs'
                                                    : 'border-border bg-card hover:border-slate-300 hover:bg-slate-50/50'
                                            }`}
                                        >
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <div className="flex items-center gap-2">
                                                        <span className="font-mono text-xs font-semibold text-primary">
                                                            {cand.number}
                                                        </span>
                                                        <StatusBadge status={cand.status} label={cand.status.replaceAll('_', ' ')} />
                                                    </div>
                                                    <div className="font-semibold text-sm text-foreground mt-1">
                                                        {cand.name}
                                                    </div>
                                                    {cand.company_name && (
                                                        <div className="text-xs text-muted-foreground flex items-center gap-1 mt-0.5">
                                                            <Building2 className="size-3 shrink-0" />
                                                            <span>{cand.company_name}</span>
                                                        </div>
                                                    )}
                                                </div>
                                                {isSelected && (
                                                    <CheckCircle2 className="size-5 text-primary shrink-0" />
                                                )}
                                            </div>

                                            <div className="mt-2.5 pt-2 border-t border-border/60 flex flex-wrap gap-1.5">
                                                {cand.match_reasons.map((reason, i) => (
                                                    <span
                                                        key={i}
                                                        className="text-[10px] font-semibold px-1.5 py-0.5 rounded-md bg-amber-100 text-amber-800"
                                                    >
                                                        {reason}
                                                    </span>
                                                ))}
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="rounded-lg border border-dashed border-border p-4 text-center text-xs text-muted-foreground mb-3">
                                No automatic duplicate candidates detected matching this lead's email, phone, or company name. Search below to look up a lead.
                            </div>
                        )}

                        {/* Search for another lead */}
                        <div className="relative">
                            <Search className="absolute left-3 top-2.5 size-4 text-muted-foreground" />
                            <Input
                                type="text"
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder="Or search lead by number, name, email, or company..."
                                className="pl-9 text-xs"
                            />
                            {isSearching && (
                                <span className="absolute right-3 top-2.5 text-xs text-muted-foreground animate-pulse">
                                    Searching...
                                </span>
                            )}
                        </div>

                        {/* Search results dropdown/list */}
                        {searchResults.length > 0 && (
                            <div className="mt-2 max-h-48 overflow-y-auto rounded-lg border border-border bg-card p-1 shadow-md space-y-1">
                                {searchResults.map((res) => (
                                    <button
                                        key={res.id}
                                        type="button"
                                        onClick={() => {
                                            handleSelectCandidate(res);
                                            setSearchQuery('');
                                            setSearchResults([]);
                                        }}
                                        className="w-full text-left px-3 py-2 text-xs rounded-md hover:bg-slate-100 flex items-center justify-between transition-colors"
                                    >
                                        <div>
                                            <span className="font-mono font-semibold text-primary mr-2">
                                                {res.number}
                                            </span>
                                            <span className="font-medium text-foreground">{res.name}</span>
                                            {res.company_name && (
                                                <span className="text-muted-foreground ml-1.5">
                                                    ({res.company_name})
                                                </span>
                                            )}
                                            {res.email && (
                                                <span className="text-muted-foreground ml-2">
                                                    — {res.email}
                                                </span>
                                            )}
                                        </div>
                                        <StatusBadge status={res.status} label={res.status} />
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Step 2: Side-by-Side Evidence Comparison */}
                    {selectedCandidate && masterRecord && losingRecord && (
                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <label className="text-sm font-semibold text-foreground">
                                    2. Side-by-Side Evidence Comparison
                                </label>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    onClick={handleSwap}
                                    className="h-8 text-xs gap-1.5"
                                    title="Click to toggle which lead is kept as the Master record"
                                >
                                    <ArrowLeftRight className="size-3.5" />
                                    <span>Swap Master & Duplicate</span>
                                </Button>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                {/* Left: Surviving Master Record */}
                                <div className="rounded-xl border-2 border-emerald-500/40 bg-emerald-50/20 p-4 space-y-3 relative">
                                    <div className="flex items-center justify-between pb-2 border-b border-emerald-500/20">
                                        <div className="flex items-center gap-1.5 text-xs font-bold text-emerald-800">
                                            <CheckCircle2 className="size-4 text-emerald-600" />
                                            <span>Master Lead (Surviving Record)</span>
                                        </div>
                                        <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">
                                            Will be updated
                                        </span>
                                    </div>

                                    <div className="space-y-2 text-xs">
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Number:</span>
                                            <span className="font-mono font-bold text-foreground">
                                                {masterRecord.number}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Full Name:</span>
                                            <span className="font-semibold text-foreground">
                                                {masterRecord.name}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Company:</span>
                                            <span className="font-medium text-foreground">
                                                {masterRecord.company_name || (
                                                    <span className="italic text-muted-foreground">
                                                        {losingRecord.company_name ? '+ Will copy from duplicate' : '—'}
                                                    </span>
                                                )}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Email:</span>
                                            <span className="font-mono text-foreground">
                                                {masterRecord.email || (
                                                    <span className="italic text-muted-foreground">
                                                        {losingRecord.email ? '+ Will copy from duplicate' : '—'}
                                                    </span>
                                                )}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Phone:</span>
                                            <span className="font-mono text-foreground">
                                                {masterRecord.phone || (
                                                    <span className="italic text-emerald-700 font-semibold">
                                                        {losingRecord.phone ? `+ ${losingRecord.phone}` : '—'}
                                                    </span>
                                                )}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Status:</span>
                                            <StatusBadge status={masterRecord.status} label={masterRecord.status} />
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Score:</span>
                                            <span className="font-semibold text-foreground">
                                                {masterRecord.score ?? (losingRecord.score ? `+ ${losingRecord.score}` : '—')}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Owner / Assignee:</span>
                                            <span className="text-foreground">
                                                {masterRecord.owner_name ?? '—'} / {masterRecord.assigned_to_name ?? '—'}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Activities / Opps:</span>
                                            <span className="text-foreground font-medium">
                                                {masterRecord.activities_count} activities, {masterRecord.opportunities_count} opps
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Created Date:</span>
                                            <span className="text-foreground">
                                                {formatDate(masterRecord.created_at)}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                {/* Right: Archived Duplicate Record */}
                                <div className="rounded-xl border-2 border-amber-500/30 bg-amber-50/20 p-4 space-y-3 relative">
                                    <div className="flex items-center justify-between pb-2 border-b border-amber-500/20">
                                        <div className="flex items-center gap-1.5 text-xs font-bold text-amber-800">
                                            <ShieldAlert className="size-4 text-amber-600" />
                                            <span>Duplicate Lead (Archived into Master)</span>
                                        </div>
                                        <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">
                                            Will be archived
                                        </span>
                                    </div>

                                    <div className="space-y-2 text-xs">
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Number:</span>
                                            <span className="font-mono font-bold text-foreground">
                                                {losingRecord.number}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Full Name:</span>
                                            <span className="font-semibold text-foreground">
                                                {losingRecord.name}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Company:</span>
                                            <span className="font-medium text-foreground">
                                                {losingRecord.company_name || '—'}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Email:</span>
                                            <span className="font-mono text-foreground">
                                                {losingRecord.email || '—'}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Phone:</span>
                                            <span className="font-mono text-foreground">
                                                {losingRecord.phone || '—'}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Status:</span>
                                            <StatusBadge status={losingRecord.status} label={losingRecord.status} />
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Score:</span>
                                            <span className="font-semibold text-foreground">
                                                {losingRecord.score ?? '—'}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Owner / Assignee:</span>
                                            <span className="text-foreground">
                                                {losingRecord.owner_name ?? '—'} / {losingRecord.assigned_to_name ?? '—'}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Activities / Opps:</span>
                                            <span className="text-foreground font-medium">
                                                {losingRecord.activities_count} activities, {losingRecord.opportunities_count} opps
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span className="text-muted-foreground">Created Date:</span>
                                            <span className="text-foreground">
                                                {formatDate(losingRecord.created_at)}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {/* Consolidation Assurances Callout */}
                            <div className="rounded-lg bg-blue-50/70 border border-blue-200/60 p-3.5 text-xs text-blue-900 space-y-1.5">
                                <div className="font-semibold flex items-center gap-1.5 text-blue-950">
                                    <Info className="size-4 text-blue-600 shrink-0" />
                                    <span>What happens during this merge:</span>
                                </div>
                                <ul className="list-disc pl-5 space-y-1 text-blue-800">
                                    <li>
                                        <strong>Transferred History:</strong> All <strong>{losingRecord.activities_count}</strong> activities, <strong>{losingRecord.opportunities_count}</strong> opportunities, campaign touches, and assignment logs from <em>{losingRecord.number}</em> will be linked to <em>{masterRecord.number}</em>.
                                    </li>
                                    <li>
                                        <strong>Preserved Details:</strong> Any missing contact fields on <em>{masterRecord.number}</em> will be populated from <em>{losingRecord.number}</em>.
                                    </li>
                                    <li>
                                        <strong>Notes & Provenance:</strong> Notes from <em>{losingRecord.number}</em> will be merged with full origin attribution.
                                    </li>
                                    <li>
                                        <strong>Archiving & Audit:</strong> <em>{losingRecord.number}</em> will be soft-deleted and an immutable snapshot recorded in Merge History.
                                    </li>
                                </ul>
                            </div>
                        </div>
                    )}

                    {/* Step 3: Reason input */}
                    {selectedCandidate && (
                        <div>
                            <label className="block text-xs font-semibold text-foreground mb-1.5">
                                3. Reason for Merge <span className="font-normal text-muted-foreground">(Optional)</span>
                            </label>
                            <Textarea
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                                placeholder="e.g. Duplicate inbound web form submission; verified same prospective client by email/phone."
                                rows={2}
                                className="text-xs"
                            />
                        </div>
                    )}
                </div>

                <DialogFooter className="p-4 px-6 border-t border-border bg-slate-50 flex items-center justify-between sm:justify-between">
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={onClose}
                        disabled={isSubmitting}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="primary"
                        onClick={handleSubmit}
                        disabled={!selectedCandidate || isSubmitting}
                        className="gap-2"
                    >
                        <GitMerge className="size-4" />
                        <span>{isSubmitting ? 'Merging Leads...' : 'Confirm & Merge Leads'}</span>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
