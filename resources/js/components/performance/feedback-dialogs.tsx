
import { router, useForm } from '@inertiajs/react';
import FormField from '@/components/ui/form-field';
import { SelectBox } from '@/components/performance/form-controls';
import FormDialog from '@/components/performance/form-dialog';
import { Textarea } from '@/components/shadcn/textarea';
import type { Option } from '@/types/performance';

export type FeedbackRequestRow = {
    id: number;
    employee: string | null;
    due_date: string | null;
};

/** Respond to a feedback request with free text. Feedback never carries a rating. */
export function RespondDialog({
    request,
    onClose,
}: {
    request: FeedbackRequestRow | null;
    onClose: () => void;
}) {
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
            description={
                request
                    ? `Write your feedback about ${request.employee ?? 'this colleague'}. It never carries a rating.`
                    : ''
            }
            confirmLabel="Send feedback"
            confirmDisabled={form.processing || form.data.body.trim().length < 5}
            onCancel={close}
            onConfirm={() =>
                request &&
                form.post(`/performance/feedback-requests/${request.id}/respond`, {
                    preserveScroll: true,
                    onSuccess: close,
                })
            }
        >
            <FormField
                label="Feedback"
                htmlFor="respond-body"
                error={form.errors.body}
                required
            >
                <Textarea
                    id="respond-body"
                    rows={5}
                    value={form.data.body}
                    onChange={(e) => form.setData('body', e.target.value)}
                />
            </FormField>
        </FormDialog>
    );
}

/** Decline is a plain action and does not require a dialog. */
export const declineRequest = (id: number) =>
    router.post(
        `/performance/feedback-requests/${id}/decline`,
        {},
        { preserveScroll: true },
    );

const kinds: Option[] = [
    { value: 'praise', label: 'Praise' },
    { value: 'constructive', label: 'Constructive' },
];

const visibilities: Option[] = [
    { value: 'shared', label: 'Shared with the employee' },
    { value: 'manager_only', label: 'Their reviewers only' },
    { value: 'private', label: 'Private (me and their manager)' },
];

export const visibilityLabel = (value: string) =>
    visibilities.find((v) => v.value === value)?.label ?? value;

/** Give feedback about another employee. Feedback never carries a rating. */
export function GiveFeedbackDialog({
    open,
    onClose,
    aboutOptions,
    onDone,
}: {
    open: boolean;
    onClose: () => void;
    aboutOptions: Option[];
    onDone?: () => void;
}) {
    const form = useForm({
        employee_profile_id: '',
        kind: 'praise',
        visibility: 'shared',
        body: '',
    });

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
            confirmDisabled={
                form.processing ||
                !form.data.employee_profile_id ||
                form.data.body.trim().length < 5
            }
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
                <FormField
                    label="About"
                    htmlFor="fb-about"
                    error={form.errors.employee_profile_id}
                    required
                >
                    <SelectBox
                        id="fb-about"
                        value={form.data.employee_profile_id}
                        onChange={(value) =>
                            form.setData('employee_profile_id', value)
                        }
                        options={aboutOptions}
                        placeholder="Choose a person"
                        invalid={!!form.errors.employee_profile_id}
                    />
                </FormField>

                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Kind"
                        htmlFor="fb-kind"
                        error={form.errors.kind}
                        required
                    >
                        <SelectBox
                            id="fb-kind"
                            value={form.data.kind}
                            onChange={(value) => form.setData('kind', value)}
                            options={kinds}
                        />
                    </FormField>

                    <FormField
                        label="Who can read it"
                        htmlFor="fb-visibility"
                        error={form.errors.visibility}
                        required
                    >
                        <SelectBox
                            id="fb-visibility"
                            value={form.data.visibility}
                            onChange={(value) =>
                                form.setData('visibility', value)
                            }
                            options={visibilities}
                        />
                    </FormField>
                </div>

                <FormField
                    label="Feedback"
                    htmlFor="fb-body"
                    error={form.errors.body}
                    required
                >
                    <Textarea
                        id="fb-body"
                        rows={4}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                    />
                </FormField>
            </div>
        </FormDialog>
    );
}
