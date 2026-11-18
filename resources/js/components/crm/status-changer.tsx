import { router } from '@inertiajs/react';
import { useState } from 'react';
import { CheckCircle2, ShieldAlert } from 'lucide-react';
import type { StatusOption } from '../../types/crm';
import Button from '../ui/button';
import InputError from '../ui/input-error';
import Select from '../ui/select';
import Textarea from '../ui/textarea';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '../shadcn/dialog';

type Props = { url: string; options: StatusOption[] };

const DISQUALIFICATION_REASONS = [
    'Budget too low right now',
    'Timing / postponed',
    'Competitor chosen',
    'No decision maker / unresponsive',
    'Not a fit for product / outside target',
    'Invalid contact info / spam',
    'Other',
];

export default function StatusChanger({ url, options }: Props) {
    const [value, setValue] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [showDisqualifyModal, setShowDisqualifyModal] = useState(false);
    const [disqualificationReason, setDisqualificationReason] = useState('');
    const [disqualificationNotes, setDisqualificationNotes] = useState('');
    const [justUpdatedStatus, setJustUpdatedStatus] = useState<string | null>(null);

    if (options.length === 0) {
        return <p className="text-sm text-muted-foreground">No further status changes are possible.</p>;
    }

    function submit() {
        if (!value) {
            setError('Choose a status first.');
            return;
        }

        if (value === 'unqualified') {
            setShowDisqualifyModal(true);
            return;
        }

        performPatch({ status: value });
    }

    function performPatch(payload: Record<string, string | null>) {
        const targetLabel = options.find((o) => (o.value ?? o.key) === payload.status)?.label ?? payload.status;
        router.patch(url, payload, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onError: (errors) => setError(errors.status ?? 'The status could not be changed.'),
            onSuccess: () => {
                setValue('');
                setError('');
                setShowDisqualifyModal(false);
                setDisqualificationReason('');
                setDisqualificationNotes('');
                if (targetLabel) {
                    setJustUpdatedStatus(targetLabel);
                    setTimeout(() => setJustUpdatedStatus(null), 6000);
                }
            },
        });
    }

    function confirmDisqualification() {
        if (!disqualificationReason) {
            setError('Please select a disqualification reason.');
            return;
        }

        performPatch({
            status: 'unqualified',
            disqualification_reason: disqualificationReason,
            qualification_notes: disqualificationNotes.trim() || null,
        });
    }

    return (
        <div>
            <div className="flex items-center gap-2">
                <Select
                    aria-label="New status"
                    value={value}
                    onChange={(event) => {
                        setValue(event.target.value);
                        setError('');
                    }}
                    hasError={error !== ''}
                    className="max-w-xs"
                >
                    <option value="">Change status to…</option>
                    {options.map((option) => {
                        const val = option.value ?? option.key ?? '';

                        return (
                            <option key={val} value={val}>
                                {option.label}
                            </option>
                        );
                    })}
                </Select>
                <Button variant="secondary" loading={busy} onClick={submit}>
                    Update status
                </Button>
            </div>
            {justUpdatedStatus && (
                <div className="mt-2 flex items-center gap-2 rounded-xl border border-emerald-600/25 bg-emerald-500/10 p-2.5 text-xs font-semibold text-emerald-800 dark:text-emerald-400 animate-in fade-in slide-in-from-top-1" role="status">
                    <CheckCircle2 className="size-4 shrink-0 text-emerald-600" />
                    <span>Status successfully updated to &ldquo;{justUpdatedStatus}&rdquo;!</span>
                </div>
            )}
            <InputError message={error} />

            <Dialog open={showDisqualifyModal} onOpenChange={setShowDisqualifyModal}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <div className="flex items-center gap-2">
                            <div className="size-8 rounded-lg bg-amber-500/10 text-amber-600 flex items-center justify-center font-bold">
                                <ShieldAlert className="size-4" />
                            </div>
                            <DialogTitle>Disqualify Lead & Move to Nurture</DialogTitle>
                        </div>
                        <DialogDescription className="text-xs">
                            Please record why this lead is being marked unqualified to support future reporting and nurture campaigns.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4 py-2">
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

                        <div>
                            <label className="block text-xs font-semibold text-foreground mb-1.5">
                                Qualification Notes / Explanation <span className="font-normal text-muted-foreground">(Optional)</span>
                            </label>
                            <Textarea
                                value={disqualificationNotes}
                                onChange={(e) => setDisqualificationNotes(e.target.value)}
                                placeholder="Explain client context or timeline for potential re-engagement..."
                                rows={3}
                                className="text-xs"
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => setShowDisqualifyModal(false)}
                            disabled={busy}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant="primary"
                            onClick={confirmDisqualification}
                            disabled={busy || !disqualificationReason}
                            loading={busy}
                        >
                            Confirm Disqualification
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
