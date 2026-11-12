import { useState, FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { UserCheck, AlertCircle } from 'lucide-react';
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

type Props = {
    open: boolean;
    onClose: () => void;
    selectedLeadIds: number[];
    users: Array<{ id: number; name: string }>;
    onSuccess: () => void;
};

export default function LeadBulkAssignModal({
    open,
    onClose,
    selectedLeadIds,
    users,
    onSuccess,
}: Props) {
    const [assignedToId, setAssignedToId] = useState<string>('');
    const [ownerId, setOwnerId] = useState<string>('');
    const [reason, setReason] = useState<string>('');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState<string | null>(null);

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        if (selectedLeadIds.length === 0) {
            setErrorMsg('No leads selected.');
            return;
        }

        setIsSubmitting(true);
        setErrorMsg(null);

        router.post(
            '/crm/leads/bulk-assign',
            {
                lead_ids: selectedLeadIds,
                new_assigned_to_id: assignedToId ? Number(assignedToId) : null,
                new_owner_id: ownerId ? Number(ownerId) : null,
                reason: reason.trim() || 'Bulk reassignment from leads table',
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
                    setErrorMsg(first ? String(first) : 'Failed to reassign leads.');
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
                            <UserCheck className="size-4" />
                        </div>
                        <DialogTitle>Bulk Assign Leads</DialogTitle>
                    </div>
                    <DialogDescription className="text-xs">
                        Assign {selectedLeadIds.length} selected lead{selectedLeadIds.length !== 1 ? 's' : ''} to an agent or owner.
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
                            Assigned Agent (Responsible Rep)
                        </label>
                        <Select
                            value={assignedToId}
                            onChange={(e) => setAssignedToId(e.target.value)}
                            className="w-full text-xs"
                        >
                            <option value="">Leave unchanged / Unassigned</option>
                            {users.map((u) => (
                                <option key={u.id} value={String(u.id)}>
                                    {u.name}
                                </option>
                            ))}
                        </Select>
                    </div>

                    <div>
                        <label className="block text-xs font-semibold text-foreground mb-1.5">
                            Lead Owner (Account Manager)
                        </label>
                        <Select
                            value={ownerId}
                            onChange={(e) => setOwnerId(e.target.value)}
                            className="w-full text-xs"
                        >
                            <option value="">Leave unchanged</option>
                            {users.map((u) => (
                                <option key={u.id} value={String(u.id)}>
                                    {u.name}
                                </option>
                            ))}
                        </Select>
                    </div>

                    <div>
                        <label className="block text-xs font-semibold text-foreground mb-1.5">
                            Reason for Assignment <span className="font-normal text-muted-foreground">(Optional)</span>
                        </label>
                        <Textarea
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            placeholder="e.g. Territory redistribution, workload rebalancing..."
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
                            disabled={isSubmitting || (!assignedToId && !ownerId)}
                        >
                            {isSubmitting ? 'Assigning...' : `Assign ${selectedLeadIds.length} Leads`}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
