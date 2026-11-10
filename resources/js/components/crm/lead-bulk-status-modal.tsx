import { useState, FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Layers, AlertCircle } from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import Button from '@/components/ui/button';
import Select from '@/components/ui/select';
import Textarea from '@/components/ui/textarea';
import type { StatusOption } from '@/types/crm';

type Props = {
    open: boolean;
    onClose: () => void;
    selectedLeadIds: number[];
    statuses: StatusOption[];
    onSuccess: () => void;
};

const DISQUALIFICATION_REASONS = [
    'Budget too low right now',
    'Timing / postponed',
    'Competitor chosen',
    'No decision maker / unresponsive',
    'Not a fit for product / outside target',
    'Invalid contact info / spam',
    'Other',
];

export default function LeadBulkStatusModal({
    open,
    onClose,
    selectedLeadIds,
    statuses,
    onSuccess,
}: Props) {
    const [targetStatus, setTargetStatus] = useState<string>('');
    const [disqualificationReason, setDisqualificationReason] = useState<string>('');
    const [reason, setReason] = useState<string>('');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState<string | null>(null);

    // Exclude converted from bulk status choices
    const bulkStatusOptions = statuses.filter(
        (s) => (s.value ?? s.key) !== 'converted'
    );

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        if (!targetStatus) {
            setErrorMsg('Please select a target status.');
            return;
        }

        if (targetStatus === 'unqualified' && !disqualificationReason) {
            setErrorMsg('Please select a disqualification reason.');
            return;
        }

        setIsSubmitting(true);
        setErrorMsg(null);

        router.post(
            '/crm/leads/bulk-status',
            {
                lead_ids: selectedLeadIds,
                status: targetStatus,
                disqualification_reason: targetStatus === 'unqualified' ? disqualificationReason : null,
                reason: reason.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsSubmitting(false);
                    onSuccess();
                    onClose();
                },
                onError: (errors) => {
                    setIsSubmitting(false);
                    const first = Object.values(errors)[0];
                    setErrorMsg(first ? String(first) : 'Failed to update lead statuses.');
                },
            }
        );
    }

    return (
        <Dialog open={open} onOpenChange={(val) => !val && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <div className="flex items-center gap-2">
                        <div className="size-8 rounded-lg bg-primary/10 text-primary flex items-center justify-center font-bold">
                            <Layers className="size-4" />
                        </div>
                        <DialogTitle>Bulk Change Lead Status</DialogTitle>
                    </div>
                    <DialogDescription className="text-xs">
                        Change the stage for {selectedLeadIds.length} selected lead{selectedLeadIds.length !== 1 ? 's' : ''}.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4 py-2">
                    {errorMsg && (
                        <div className="rounded-lg border border-destructive/20 bg-destructive/10 p-3 text-xs text-destructive flex items-center gap-2">
                            <AlertCircle className="size-4 shrink-0" />
                            <span>{errorMsg}</span>
                        </div>
                    )}

                    <div>
                        <label className="block text-xs font-semibold text-foreground mb-1.5">
                            Target Status
                        </label>
                        <Select
                            value={targetStatus}
                            onChange={(e) => setTargetStatus(e.target.value)}
                            className="w-full text-xs"
                        >
                            <option value="">Select status…</option>
                            {bulkStatusOptions.map((s) => (
                                <option key={s.value ?? s.key} value={s.value ?? s.key}>
                                    {s.label}
                                </option>
                            ))}
                        </Select>
                        <p className="text-[11px] text-muted-foreground mt-1">
                            Note: Status transitions respect valid workflow rules for each lead. Ineligible transitions will be skipped.
                        </p>
                    </div>

                    {targetStatus === 'unqualified' && (
                        <div>
                            <label className="block text-xs font-semibold text-foreground mb-1.5">
                                Disqualification Reason <span className="text-destructive">*</span>
                            </label>
                            <Select
                                value={disqualificationReason}
                                onChange={(e) => setDisqualificationReason(e.target.value)}
                                className="w-full text-xs"
                            >
                                <option value="">Select reason…</option>
                                {DISQUALIFICATION_REASONS.map((r) => (
                                    <option key={r} value={r}>
                                        {r}
                                    </option>
                                ))}
                            </Select>
                        </div>
                    )}

                    <div>
                        <label className="block text-xs font-semibold text-foreground mb-1.5">
                            Notes / Justification <span className="font-normal text-muted-foreground">(Optional)</span>
                        </label>
                        <Textarea
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            placeholder="e.g. Mass review of stale leads, moved to nurture..."
                            rows={2}
                            className="text-xs"
                        />
                    </div>

                    <DialogFooter className="pt-2">
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={onClose}
                            disabled={isSubmitting}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant="primary"
                            disabled={isSubmitting || !targetStatus || (targetStatus === 'unqualified' && !disqualificationReason)}
                        >
                            {isSubmitting ? 'Updating...' : `Update ${selectedLeadIds.length} Leads`}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
