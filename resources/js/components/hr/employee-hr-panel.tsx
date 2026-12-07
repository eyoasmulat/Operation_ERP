
import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import YajraTable, { type YajraColumn } from '../common/yajra-table';
import {
    Badge,
    Card,
    ConfirmationModal,
    Field,
    dangerButton,
    formatDateTime,
    inputClass,
    linkButton,
    primaryButton,
    statusTone,
} from '../access/ui';

type TemplateOption = {
    id: number;
    name: string;
    code: string;
    is_default: boolean;
    steps_count: number;
};

const visitOpts = { preserveScroll: true } as const;

const documentCategories = [
    { value: 'cv', label: 'CV / Resume' },
    { value: 'contract', label: 'Employment Contract' },
    { value: 'qualification', label: 'Qualification / Certificate' },
    { value: 'identification', label: 'Identification' },
    { value: 'other', label: 'Other' },
] as const;

const trainingColumns: YajraColumn[] = [
    { data: 'title', title: 'Title' },
    { data: 'kind', title: 'Type', searchable: false },
    { data: 'completed_on', title: 'Completed', searchable: false },
    { data: 'expires_on', title: 'Expires', searchable: false },
    {
        data: 'actions',
        title: 'Actions',
        orderable: false,
        searchable: false,
        className: 'text-right w-24',
    },
];

const documentColumns: YajraColumn[] = [
    { data: 'title', title: 'Title' },
    { data: 'category', title: 'Category', searchable: false },
    { data: 'expires_on', title: 'Expires', searchable: false },
    {
        data: 'actions',
        title: 'Actions',
        orderable: false,
        searchable: false,
        className: 'text-right w-24',
    },
];

export type HrPanelData = {
    cases: {
        id: number;
        type: 'onboarding' | 'offboarding';
        status: 'open' | 'completed' | 'cancelled';
        template: { id: number; name: string; code: string } | null;
        effective_date: string | null;
        reason: string | null;
        notes: string | null;
        completed_at: string | null;
        steps: {
            id: number;
            title: string;
            is_required: boolean;
            completed_at: string | null;
        }[];
        progress: {
            required_total: number;
            required_done: number;
            optional_total: number;
            optional_done: number;
        };
    }[];
    assignment: {
        has_unit: boolean;
        has_job_title: boolean;
        ready_for_onboarding: boolean;
    };
    training: {
        id: number;
        kind: string;
        title: string;
        provider: string | null;
        completed_on: string | null;
        expires_on: string | null;
    }[];
    documents: {
        id: number;
        category: string;
        title: string;
        original_name: string;
        size: number;
        expires_on: string | null;
    }[] | null;
    document_rules: {
        max_kb: number;
        mimes: string[];
    };
    history: {
        id: number;
        action: string;
        actor: string | null;
        at: string | null;
    }[];
    templates: {
        onboarding: TemplateOption[];
        offboarding: TemplateOption[];
    };
    can: {
        onboard: boolean;
        offboard: boolean;
        manageLifecycleTemplates: boolean;
        viewDepartureReason: boolean;
        manageTraining: boolean;
        viewDocuments: boolean;
        manageDocuments: boolean;
    };
};

function CaseCard({
    employeeId,
    item,
    canAct,
    assignmentReady,
}: {
    employeeId: number;
    item: HrPanelData['cases'][number];
    canAct: boolean;
    assignmentReady: boolean;
}) {
    const base = `/employees/${employeeId}/lifecycle/${item.id}`;
    const step = useForm({ title: '', is_required: true });
    const [confirmation, setConfirmation] = useState<'complete' | 'cancel' | null>(null);

    const open = item.status === 'open';
    const canCompleteOnboarding = item.type !== 'onboarding' || assignmentReady;

    function addStep(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        step.post(`${base}/steps`, {
            ...visitOpts,
            onSuccess: () => step.reset(),
        });
    }

    return (
        <div
            className={`rounded-lg border p-4 ${
                open ? 'border-slate-200 bg-white' : 'border-slate-100 bg-slate-50'
            }`}
        >
            <div className="flex flex-wrap items-center gap-3 text-sm">
                <span className="font-medium capitalize text-slate-900">
                    {item.type}
                </span>

                <Badge tone={statusTone(item.status)}>
                    {item.status}
                </Badge>

                {item.template && (
                    <span className="text-slate-600">
                        Checklist: {item.template.name}
                    </span>
                )}

                {item.effective_date && (
                    <span className="text-slate-600">
                        {item.type === 'onboarding' ? 'Start' : 'Last working day'}:{' '}
                        {item.effective_date}
                    </span>
                )}
            </div>

            <p className="mt-2 text-xs text-slate-500">
                Required {item.progress.required_done}/{item.progress.required_total}
                {item.progress.optional_total > 0 &&
                    ` · Optional ${item.progress.optional_done}/${item.progress.optional_total}`}
                {!open &&
                    item.progress.optional_total > item.progress.optional_done &&
                    ' · Some optional steps were left open'}
            </p>

            {item.reason && (
                <p className="mt-2 text-sm text-slate-700">
                    Reason: {item.reason}
                </p>
            )}

            {item.notes && (
                <p className="mt-1 text-sm text-slate-600">
                    {item.notes}
                </p>
            )}

            {open && item.type === 'onboarding' && !assignmentReady && (
                <p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-amber-200">
                    Assign a primary unit and job title on the employee record
                    before you can complete onboarding.{' '}
                    <Link
                        href={`/employees/${employeeId}/edit`}
                        className="font-medium underline"
                    >
                        Edit employee
                    </Link>
                </p>
            )}

            <ul className="mt-3 space-y-1 text-sm">
                {item.steps.length === 0 && (
                    <li className="text-slate-500">No steps yet.</li>
                )}

                {item.steps.map((s) => (
                    <li key={s.id} className="flex flex-wrap items-center gap-3">
                        <input
                            type="checkbox"
                            checked={s.completed_at !== null}
                            disabled={!open || !canAct}
                            onChange={() =>
                                router.post(
                                    `${base}/steps/${s.id}/toggle`,
                                    {},
                                    visitOpts,
                                )
                            }
                        />

                        <span
                            className={
                                s.completed_at
                                    ? 'text-slate-500 line-through'
                                    : 'text-slate-900'
                            }
                        >
                            {s.title}
                        </span>

                        <Badge tone={s.is_required ? 'amber' : 'slate'}>
                            {s.is_required ? 'required' : 'optional'}
                        </Badge>

                        {!open && s.completed_at === null && (
                            <span className="text-xs text-slate-400">
                                not done
                            </span>
                        )}

                        {open && canAct && !s.completed_at && (
                            <button
                                type="button"
                                className={dangerButton}
                                onClick={() =>
                                    router.delete(
                                        `${base}/steps/${s.id}`,
                                        visitOpts,
                                    )
                                }
                            >
                                Remove
                            </button>
                        )}
                    </li>
                ))}
            </ul>

            {open && canAct && (
                <>
                    <form
                        onSubmit={addStep}
                        className="mt-3 flex flex-wrap items-end gap-3"
                        noValidate
                    >
                        <Field
                            label="Add a step"
                            htmlFor={`step_${item.id}`}
                            error={step.errors.title}
                        >
                            <input
                                id={`step_${item.id}`}
                                className={inputClass}
                                value={step.data.title}
                                onChange={(e) =>
                                    step.setData('title', e.target.value)
                                }
                            />
                        </Field>

                        <label className="mb-2 flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                checked={step.data.is_required}
                                onChange={(e) =>
                                    step.setData('is_required', e.target.checked)
                                }
                            />
                            Required
                        </label>

                        <button
                            type="submit"
                            className={primaryButton}
                            disabled={step.processing}
                        >
                            Add
                        </button>
                    </form>

                    <div className="mt-4 flex flex-wrap gap-4">
                        <button
                            type="button"
                            className={primaryButton}
                            disabled={!canCompleteOnboarding}
                            title={
                                !canCompleteOnboarding
                                    ? 'Assign unit and job title first'
                                    : undefined
                            }
                            onClick={() => {
                                if (!canCompleteOnboarding) {
                                    return;
                                }

                                setConfirmation('complete');
                            }}
                        >
                            Complete {item.type}
                        </button>

                        <button
                            type="button"
                            className={linkButton}
                            onClick={() => setConfirmation('cancel')}
                        >
                            Cancel process
                        </button>
                    </div>
                </>
            )}

            <ConfirmationModal
                open={confirmation !== null}
                title={
                    confirmation === 'complete'
                        ? `Complete ${item.type}?`
                        : `Cancel ${item.type}?`
                }
                description={
                    confirmation === 'complete'
                        ? item.type === 'offboarding'
                            ? 'The login will be deactivated when offboarding is completed. Records and history are kept.'
                            : 'This will mark onboarding as completed and make the employee active.'
                        : `The ${item.type} checklist will be closed. Its steps will stay on the history record.`
                }
                confirmLabel={
                    confirmation === 'complete'
                        ? `Complete ${item.type}`
                        : `Cancel ${item.type}`
                }
                confirmClassName={
                    confirmation === 'complete' ? primaryButton : dangerButton
                }
                onCancel={() => setConfirmation(null)}
                onConfirm={() => {
                    if (confirmation === 'complete') {
                        router.post(`${base}/complete`, {}, visitOpts);
                    } else {
                        router.post(`${base}/cancel`, {}, visitOpts);
                    }

                    setConfirmation(null);
                }}
            />
        </div>
    );
}

export type HrSection =
    | 'onboarding'
    | 'training'
    | 'documents'
    | 'history';

/** Renders one section of the HR data; the employee profile shows each section in its own tab. */
export default function EmployeeHrPanel({
    employeeId,
    hr,
    section,
}: {
    employeeId: number;
    hr: HrPanelData;
    section: HrSection;
}) {
    const errors = usePage().props.errors as
        | Record<string, string>
        | undefined;

    const [showOff, setShowOff] = useState(false);
    const [showHistory, setShowHistory] = useState(false);
    const [trainingReload, setTrainingReload] = useState(0);
    const [documentsReload, setDocumentsReload] = useState(0);

    const [removeTarget, setRemoveTarget] = useState<{
        kind: 'training' | 'document';
        id: string;
        title: string;
    } | null>(null);

    const defaultOnboarding = hr.templates.onboarding.find(
        (t) => t.is_default,
    )?.id;

    const defaultOffboarding = hr.templates.offboarding.find(
        (t) => t.is_default,
    )?.id;

    const onboarding = useForm({
        effective_date: '',
        notes: '',
        template_id: defaultOnboarding ? String(defaultOnboarding) : '',
    });

    const offboarding = useForm({
        effective_date: '',
        reason: '',
        notes: '',
        template_id: defaultOffboarding ? String(defaultOffboarding) : '',
    });

    const training = useForm({
        kind: 'training',
        title: '',
        provider: '',
        completed_on: '',
        expires_on: '',
        notes: '',
    });

    // CV / Resume is the default document category and title.
    const document = useForm<{
        category: string;
        title: string;
        expires_on: string;
        file: File | null;
    }>({
        category: 'cv',
        title: 'Resume',
        expires_on: '',
        file: null,
    });

    const openCases = hr.cases.filter((c) => c.status === 'open');
    const closedCases = hr.cases.filter((c) => c.status !== 'open');

    const openOnboarding = openCases.some(
        (c) => c.type === 'onboarding',
    );

    const openOffboarding = openCases.some(
        (c) => c.type === 'offboarding',
    );

    const ready = hr.assignment.ready_for_onboarding;

    function confirmRemove() {
        if (!removeTarget || !/^\d+$/.test(removeTarget.id)) {
            setRemoveTarget(null);
            return;
        }

        if (removeTarget.kind === 'training') {
            router.delete(
                `/employees/${employeeId}/training/${removeTarget.id}`,
                {
                    ...visitOpts,
                    onSuccess: () =>
                        setTrainingReload((key) => key + 1),
                },
            );
        } else {
            router.delete(
                `/employees/${employeeId}/documents/${removeTarget.id}`,
                {
                    ...visitOpts,
                    onSuccess: () =>
                        setDocumentsReload((key) => key + 1),
                },
            );
        }

        setRemoveTarget(null);
    }

    return (
        <>
            <ConfirmationModal
                open={removeTarget !== null}
                title={
                    removeTarget?.kind === 'document'
                        ? `Remove document "${removeTarget.title}"?`
                        : `Remove "${removeTarget?.title ?? ''}"?`
                }
                description={
                    removeTarget?.kind === 'document'
                        ? 'The document is removed from the list. The file itself is retained and the removal is kept in the history.'
                        : 'The record is removed from the list. The removal is kept in the history.'
                }
                confirmLabel="Remove"
                confirmClassName={dangerButton}
                onCancel={() => setRemoveTarget(null)}
                onConfirm={confirmRemove}
            />

            {errors?.access && (
                <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800 ring-1 ring-red-200">
                    {errors.access}
                </p>
            )}

            {section === 'onboarding' && (
                <Card
                    title="Onboarding and offboarding"
                    description="Start from a checklist template, then tick steps. Required steps block completion; optional steps may stay open and remain on the record. Completing offboarding deactivates the login."
                >
                    {hr.can.manageLifecycleTemplates && (
                        <p className="mb-4 text-sm">
                            <Link
                                href="/employees/lifecycle-templates"
                                className={linkButton}
                            >
                                Manage checklist templates
                            </Link>
                        </p>
                    )}

                    <div className="space-y-4">
                        {openCases.length === 0 && (
                            <p className="text-sm text-slate-500">
                                No open process.
                            </p>
                        )}

                        {openCases.map((item) => (
                            <CaseCard
                                key={item.id}
                                employeeId={employeeId}
                                item={item}
                                canAct={
                                    item.type === 'onboarding'
                                        ? hr.can.onboard
                                        : hr.can.offboard
                                }
                                assignmentReady={ready}
                            />
                        ))}
                    </div>

                    {closedCases.length > 0 && (
                        <div className="mt-5 border-t border-slate-100 pt-4">
                            <button
                                type="button"
                                className={linkButton}
                                onClick={() =>
                                    setShowHistory((v) => !v)
                                }
                            >
                                {showHistory ? 'Hide' : 'Show'} previous
                                processes ({closedCases.length})
                            </button>

                            {showHistory && (
                                <div className="mt-3 space-y-3">
                                    {closedCases.map((item) => (
                                        <CaseCard
                                            key={item.id}
                                            employeeId={employeeId}
                                            item={item}
                                            canAct={false}
                                            assignmentReady={ready}
                                        />
                                    ))}
                                </div>
                            )}
                        </div>
                    )}

                    {hr.can.onboard && !openOnboarding && (
                        <form
                            className="mt-5 grid gap-4 sm:grid-cols-2"
                            noValidate
                            onSubmit={(e) => {
                                e.preventDefault();

                                if (!ready) {
                                    return;
                                }

                                onboarding.transform((data) => ({
                                    ...data,
                                    template_id:
                                        data.template_id === ''
                                            ? null
                                            : data.template_id,
                                }));

                                onboarding.post(
                                    `/employees/${employeeId}/onboarding/start`,
                                    {
                                        ...visitOpts,
                                        onSuccess: () =>
                                            onboarding.reset(
                                                'effective_date',
                                                'notes',
                                            ),
                                    },
                                );
                            }}
                        >
                            {!ready && (
                                <p className="sm:col-span-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-amber-200">
                                    {!hr.assignment.has_unit &&
                                    !hr.assignment.has_job_title
                                        ? 'Assign a primary unit and job title before starting onboarding.'
                                        : !hr.assignment.has_unit
                                          ? 'Assign a primary unit before starting onboarding.'
                                          : 'Enter a job title before starting onboarding.'}{' '}
                                    <Link
                                        href={`/employees/${employeeId}/edit`}
                                        className="font-medium underline"
                                    >
                                        Edit employee
                                    </Link>
                                </p>
                            )}

                            <Field
                                label="Checklist template"
                                htmlFor="onb_template"
                                error={onboarding.errors.template_id}
                                hint="Blank starts with no steps. Default is selected when one exists."
                            >
                                <select
                                    id="onb_template"
                                    className={inputClass}
                                    value={onboarding.data.template_id}
                                    onChange={(e) =>
                                        onboarding.setData(
                                            'template_id',
                                            e.target.value,
                                        )
                                    }
                                    disabled={!ready}
                                >
                                    <option value="">Blank checklist</option>
                                    {hr.templates.onboarding.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.name}
                                            {t.is_default ? ' (default)' : ''} —{' '}
                                            {t.steps_count} steps
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field
                                label="Start date (optional)"
                                htmlFor="onb_date"
                                error={onboarding.errors.effective_date}
                            >
                                <input
                                    id="onb_date"
                                    type="date"
                                    className={inputClass}
                                    value={onboarding.data.effective_date}
                                    onChange={(e) =>
                                        onboarding.setData(
                                            'effective_date',
                                            e.target.value,
                                        )
                                    }
                                    disabled={!ready}
                                />
                            </Field>

                            <Field
                                label="Notes (optional)"
                                htmlFor="onb_notes"
                                error={onboarding.errors.notes}
                            >
                                <input
                                    id="onb_notes"
                                    className={inputClass}
                                    value={onboarding.data.notes}
                                    onChange={(e) =>
                                        onboarding.setData(
                                            'notes',
                                            e.target.value,
                                        )
                                    }
                                    disabled={!ready}
                                />
                            </Field>

                            <div className="sm:col-span-2">
                                <button
                                    type="submit"
                                    className={primaryButton}
                                    disabled={onboarding.processing || !ready}
                                >
                                    Start onboarding
                                </button>
                            </div>
                        </form>
                    )}

                    {hr.can.offboard && !openOffboarding && (
                        <div className="mt-5">
                            {!showOff ? (
                                <button
                                    type="button"
                                    className={dangerButton}
                                    onClick={() => setShowOff(true)}
                                >
                                    Start offboarding
                                </button>
                            ) : (
                                <form
                                    className="grid gap-4 sm:grid-cols-2"
                                    noValidate
                                    onSubmit={(e) => {
                                        e.preventDefault();

                                        offboarding.transform((data) => ({
                                            ...data,
                                            template_id:
                                                data.template_id === ''
                                                    ? null
                                                    : data.template_id,
                                        }));

                                        offboarding.post(
                                            `/employees/${employeeId}/offboarding/start`,
                                            {
                                                ...visitOpts,
                                                onSuccess: () => {
                                                    offboarding.reset();
                                                    setShowOff(false);
                                                },
                                            },
                                        );
                                    }}
                                >
                                    <Field
                                        label="Checklist template"
                                        htmlFor="off_template"
                                        error={offboarding.errors.template_id}
                                    >
                                        <select
                                            id="off_template"
                                            className={inputClass}
                                            value={offboarding.data.template_id}
                                            onChange={(e) =>
                                                offboarding.setData(
                                                    'template_id',
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                Blank checklist
                                            </option>
                                            {hr.templates.offboarding.map(
                                                (t) => (
                                                    <option
                                                        key={t.id}
                                                        value={t.id}
                                                    >
                                                        {t.name}
                                                        {t.is_default
                                                            ? ' (default)'
                                                            : ''}{' '}
                                                        — {t.steps_count} steps
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </Field>

                                    <Field
                                        label="Last working day"
                                        htmlFor="off_date"
                                        error={offboarding.errors.effective_date}
                                    >
                                        <input
                                            id="off_date"
                                            type="date"
                                            required
                                            aria-invalid={
                                                offboarding.errors.effective_date
                                                    ? 'true'
                                                    : 'false'
                                            }
                                            className={inputClass}
                                            value={
                                                offboarding.data.effective_date
                                            }
                                            onChange={(e) =>
                                                offboarding.setData(
                                                    'effective_date',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>

                                    {hr.can.viewDepartureReason && (
                                        <Field
                                            label="Departure reason (restricted)"
                                            htmlFor="off_reason"
                                            error={offboarding.errors.reason}
                                        >
                                            <input
                                                id="off_reason"
                                                className={inputClass}
                                                value={offboarding.data.reason}
                                                onChange={(e) =>
                                                    offboarding.setData(
                                                        'reason',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    )}

                                    <div className="sm:col-span-2 flex gap-3">
                                        {errors?.access && (
                                            <p
                                                role="alert"
                                                className="sm:col-span-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800 ring-1 ring-red-200"
                                            >
                                                {errors.access}
                                            </p>
                                        )}

                                        <button
                                            type="submit"
                                            className={primaryButton}
                                            disabled={offboarding.processing}
                                        >
                                            Start offboarding
                                        </button>

                                        <button
                                            type="button"
                                            className={linkButton}
                                            onClick={() => setShowOff(false)}
                                        >
                                            Never mind
                                        </button>
                                    </div>
                                </form>
                            )}
                        </div>
                    )}
                </Card>
            )}

            {section === 'training' && (
                <Card title="Training and qualifications">
                    <YajraTable
                        ajaxUrl={`/employees/${employeeId}/training/data`}
                        columns={trainingColumns}
                        order={[2, 'desc']}
                        pageLength={10}
                        reloadKey={trainingReload}
                        emptyMessage="No records."
                        searchPlaceholder="Search by title or provider"
                        onAction={(action, data) => {
                            if (action === 'remove-training') {
                                setRemoveTarget({
                                    kind: 'training',
                                    id: data.id ?? '',
                                    title: data.title ?? '',
                                });
                            }
                        }}
                    />

                    {hr.can.manageTraining && (
                        <form
                            className="mt-5 grid gap-4 sm:grid-cols-2"
                            noValidate
                            onSubmit={(e) => {
                                e.preventDefault();

                                training.post(
                                    `/employees/${employeeId}/training`,
                                    {
                                        ...visitOpts,
                                        onSuccess: () => {
                                            training.reset();
                                            setTrainingReload(
                                                (key) => key + 1,
                                            );
                                        },
                                    },
                                );
                            }}
                        >
                            <Field
                                label="Type"
                                htmlFor="tr_kind"
                                error={training.errors.kind}
                            >
                                <select
                                    id="tr_kind"
                                    className={inputClass}
                                    value={training.data.kind}
                                    onChange={(e) =>
                                        training.setData(
                                            'kind',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="training">Training</option>
                                    <option value="qualification">
                                        Qualification
                                    </option>
                                </select>
                            </Field>

                            <Field
                                label="Title"
                                htmlFor="tr_title"
                                error={training.errors.title}
                            >
                                <input
                                    id="tr_title"
                                    className={inputClass}
                                    value={training.data.title}
                                    onChange={(e) =>
                                        training.setData(
                                            'title',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>

                            <Field
                                label="Provider"
                                htmlFor="tr_provider"
                                error={training.errors.provider}
                            >
                                <input
                                    id="tr_provider"
                                    className={inputClass}
                                    value={training.data.provider}
                                    onChange={(e) =>
                                        training.setData(
                                            'provider',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>

                            <Field
                                label="Completed on"
                                htmlFor="tr_done"
                                error={training.errors.completed_on}
                            >
                                <input
                                    id="tr_done"
                                    type="date"
                                    className={inputClass}
                                    value={training.data.completed_on}
                                    onChange={(e) =>
                                        training.setData(
                                            'completed_on',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>

                            <Field
                                label="Expires on"
                                htmlFor="tr_exp"
                                error={training.errors.expires_on}
                            >
                                <input
                                    id="tr_exp"
                                    type="date"
                                    className={inputClass}
                                    value={training.data.expires_on}
                                    onChange={(e) =>
                                        training.setData(
                                            'expires_on',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>

                            <div className="flex items-end">
                                <button
                                    type="submit"
                                    className={primaryButton}
                                    disabled={training.processing}
                                >
                                    Add record
                                </button>
                            </div>
                        </form>
                    )}
                </Card>
            )}

            {section === 'documents' && hr.documents !== null && (
                <Card
                    title="Employment documents"
                    description={`Private files. Allowed: ${hr.document_rules.mimes.join(', ')}, up to ${Math.round(hr.document_rules.max_kb / 1024)} MB.`}
                >
                    <YajraTable
                        ajaxUrl={`/employees/${employeeId}/documents/data`}
                        columns={documentColumns}
                        order={[0, 'asc']}
                        pageLength={10}
                        reloadKey={documentsReload}
                        emptyMessage="No documents."
                        searchPlaceholder="Search by title or file name"
                        onAction={(action, data) => {
                            const id = data.id ?? '';

                            if (!/^\d+$/.test(id)) {
                                return;
                            }

                            if (action === 'remove-document') {
                                setRemoveTarget({
                                    kind: 'document',
                                    id,
                                    title: data.title ?? '',
                                });
                                return;
                            }

                            if (action === 'download-document') {
                                window.location.href =
                                    `/employees/${employeeId}/documents/${id}/download`;
                            }
                        }}
                    />

                    {hr.can.manageDocuments && (
                        <form
                            className="mt-5 grid gap-4 sm:grid-cols-2"
                            noValidate
                            onSubmit={(e) => {
                                e.preventDefault();

                                document.post(
                                    `/employees/${employeeId}/documents`,
                                    {
                                        forceFormData: true,
                                        ...visitOpts,
                                        onSuccess: () => {
                                            document.reset();
                                            setDocumentsReload(
                                                (key) => key + 1,
                                            );
                                        },
                                    },
                                );
                            }}
                        >
                            <Field
                                label="Document category"
                                htmlFor="doc_cat"
                                error={document.errors.category}
                            >
                                <select
                                    id="doc_cat"
                                    className={inputClass}
                                    value={document.data.category}
                                    onChange={(e) => {
                                        const category = e.target.value;

                                        document.setData((data) => ({
                                            ...data,
                                            category,
                                            title:
                                                category === 'cv'
                                                    ? 'Resume'
                                                    : data.title === 'Resume'
                                                      ? ''
                                                      : data.title,
                                        }));
                                    }}
                                >
                                    {documentCategories.map((category) => (
                                        <option
                                            key={category.value}
                                            value={category.value}
                                        >
                                            {category.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field
                                label="Document title"
                                htmlFor="doc_title"
                                error={document.errors.title}
                            >
                                <input
                                    id="doc_title"
                                    className={inputClass}
                                    placeholder="e.g. Resume, CV 2026"
                                    value={document.data.title}
                                    onChange={(e) =>
                                        document.setData(
                                            'title',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>

                            <Field
                                label="Expires on (optional)"
                                htmlFor="doc_exp"
                                error={document.errors.expires_on}
                            >
                                <input
                                    id="doc_exp"
                                    type="date"
                                    className={inputClass}
                                    value={document.data.expires_on}
                                    onChange={(e) =>
                                        document.setData(
                                            'expires_on',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>

                            <Field
                                label="CV / document file"
                                htmlFor="doc_file"
                                error={document.errors.file}
                                hint="Select a PDF, DOC, or DOCX file."
                            >
                                <input
                                    id="doc_file"
                                    type="file"
                                    accept=".pdf,.doc,.docx"
                                    className={inputClass}
                                    onChange={(e) =>
                                        document.setData(
                                            'file',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                            </Field>

                            <div className="sm:col-span-2">
                                <button
                                    type="submit"
                                    className={primaryButton}
                                    disabled={
                                        document.processing ||
                                        document.data.file === null
                                    }
                                >
                                    {document.processing
                                        ? 'Uploading...'
                                        : document.data.category === 'cv'
                                          ? 'Upload CV'
                                          : 'Upload document'}
                                </button>
                            </div>
                        </form>
                    )}
                </Card>
            )}

            {section === 'history' && hr.history.length > 0 && (
                <Card title="HR history">
                    <ul className="space-y-1 text-sm text-slate-700">
                        {hr.history.map((h) => (
                            <li key={h.id}>
                                <span className="font-mono text-xs text-slate-500">
                                    {formatDateTime(h.at)}
                                </span>{' '}
                                {h.action
                                    .replace('.', ' ')
                                    .replace('_', ' ')}
                                {h.actor ? ` by ${h.actor}` : ''}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
        </>
    );
}
