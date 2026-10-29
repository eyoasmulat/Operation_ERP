import { router, useForm } from '@inertiajs/react';
import { FormRow, SelectBox } from '@/components/performance/form-controls';
import FormDialog from '@/components/performance/form-dialog';
import { Textarea } from '@/components/shadcn/textarea';
import type { Option } from '@/types/performance';

export type FeedbackRequestRow = { id: number; employee: string | null; due_date: string | null };

/** "Respond" on a feedback request: one free-text answer. Feedback never carries a rating. */
export function RespondDialog({ request, onClose }: { request: FeedbackRequestRow | null; onClose: () => void }) {
    const form = useForm({ body: '' });

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    return (
        <FormDialog
            open={request !== null}
            title="Respond to feedback request"
            description={request ? `Write your feedback about ${request.employee ?? 'this colleague'}. It never carries a rating.` : ''}
            confirmLabel="Send feedback"
            confirmDisabled={form.processing || form.data.body.trim() === ''}
            onCancel={close}
            onConfirm={() => request && form.post(`/performance/feedback-requests/${request.id}/respond`, { preserveScroll: true, onSuccess: close })}
        >
            <FormRow label="Feedback" htmlFor="respond-body" error={form.errors.body}>
                <Textarea id="respond-body" rows={5} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
            </FormRow>
        </FormDialog>
    );
}

/** "Decline" is a plain action with no text, so it does not need a dialog. */
export const declineRequest = (id: number) => router.post(`/performance/feedback-requests/${id}/decline`, {}, { preserveScroll: true });

const kinds: Option[] = [
    { value: 'praise', label: 'Praise' },
    { value: 'constructive', label: 'Constructive' },
];

const visibilities: Option[] = [
    { value: 'shared', label: 'Shared with the employee' },
    { value: 'manager_only', label: 'Their reviewers only' },
    { value: 'private', label: 'Private (me and their manager)' },
];

export const visibilityLabel = (value: string) => visibilities.find((v) => v.value === value)?.label ?? value;

/** The "Give feedback" modal of the design. `aboutOptions` are the people the viewer may give feedback about. */
export function GiveFeedbackDialog({ open, onClose, aboutOptions, onDone }: { open: boolean; onClose: () => void; aboutOptions: Option[]; onDone?: () => void }) {
    const form = useForm({ employee_profile_id: '', kind: 'praise', visibility: 'shared', body: '' });

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    return (
        <FormDialog
            open={open}
            title="Give feedback"
            description="Feedback never carries a rating."
            confirmLabel="Send feedback"
            confirmDisabled={form.processing}
            onCancel={close}
            onConfirm={() =>
                form.post('/performance/feedback', {
                    preserveScroll: true,
                    onSuccess: () => {
                        onDone?.();
                        close();
                    },
                })
            }
        >
            <div className="space-y-4">
                <FormRow label="About" htmlFor="fb-about" error={form.errors.employee_profile_id}>
                    <SelectBox id="fb-about" value={form.data.employee_profile_id} onChange={(v) => form.setData('employee_profile_id', v)} options={aboutOptions} placeholder="Choose a person" invalid={!!form.errors.employee_profile_id} />
                </FormRow>
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormRow label="Kind" htmlFor="fb-kind" error={form.errors.kind}>
                        <SelectBox id="fb-kind" value={form.data.kind} onChange={(v) => form.setData('kind', v)} options={kinds} />
                    </FormRow>
                    <FormRow label="Who can read it" htmlFor="fb-visibility" error={form.errors.visibility}>
                        <SelectBox id="fb-visibility" value={form.data.visibility} onChange={(v) => form.setData('visibility', v)} options={visibilities} />
                    </FormRow>
                </div>
                <FormRow label="Feedback" htmlFor="fb-body" error={form.errors.body}>
                    <Textarea id="fb-body" rows={4} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                </FormRow>
            </div>
        </FormDialog>
    );
}
