import { useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    Calendar,
    CheckCircle2,
    Edit3,
    FolderKanban,
    ListChecks,
    Send,
    X,
} from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

export type ShareWithOpsTarget =
    | {
          type: 'project';
          projectId: number;
          projectNumber: string;
          title: string;
          statusLabel: string;
          unit: string | null;
          leadOrOwner: string | null;
          dueDate: string | null;
          progressPercent: number | null;
      }
    | {
          type: 'task';
          projectId: number;
          taskId: number;
          taskNumber: string;
          title: string;
          statusLabel: string;
          unit: string | null;
          assignee: string | null;
          dueDate: string | null;
      };

function initials(name: string | null): string {
    if (!name) {
        return '?';
    }
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');
}

export default function ShareWithOpsModal({
    target,
    onClose,
    onShared,
}: {
    target: ShareWithOpsTarget | null;
    onClose: () => void;
    onShared?: () => void;
}) {
    const [customizeMode, setCustomizeMode] = useState(false);

    const form = useForm({
        task_id: '',
        curated_title: '',
        summary: '',
        urgency: 'normal',
    });

    useEffect(() => {
        if (!target) {
            return;
        }
        setCustomizeMode(false);
        form.clearErrors();
        form.setData({
            task_id: target.type === 'task' ? String(target.taskId) : '',
            curated_title: target.title,
            summary: '',
            urgency: 'normal',
        });
    }, [target]);

    useEffect(() => {
        if (!target) {
            return;
        }
        function handleKeyDown(e: KeyboardEvent) {
            if (e.key === 'Escape') {
                onClose();
            }
        }
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [target, onClose]);

    if (!target) {
        return null;
    }

    const isTask = target.type === 'task';
    const workerName = isTask ? target.assignee : target.leadOrOwner;

    function sendAsIs() {
        if (!target) {
            return;
        }
        form.transform(() => ({
            task_id: target.type === 'task' ? String(target.taskId) : '',
            curated_title: target.title,
            summary: '',
            urgency: 'normal',
        }));
        form.post(`/projects/${target.projectId}/escalations`, {
            preserveScroll: true,
            onSuccess: () => {
                onShared?.();
                onClose();
            },
        });
    }

    function submitCustomized(e: FormEvent) {
        e.preventDefault();
        if (!target) {
            return;
        }
        form.transform((data) => data);
        form.post(`/projects/${target.projectId}/escalations`, {
            preserveScroll: true,
            onSuccess: () => {
                onShared?.();
                onClose();
            },
        });
    }

    return (
        <div
            className="fixed inset-0 z-40 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="share-ops-modal-title"
            onClick={(e) => {
                if (e.target === e.currentTarget && !form.processing) {
                    onClose();
                }
            }}
        >
            <div className="w-full max-w-xl overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
                {/* Header */}
                <div className="flex items-start justify-between gap-4 border-b border-border/80 bg-muted/30 px-6 py-5">
                    <div className="flex items-start gap-3 min-w-0">
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            {isTask ? <ListChecks className="size-5" /> : <FolderKanban className="size-5" />}
                        </div>
                        <div className="min-w-0">
                            <h2
                                id="share-ops-modal-title"
                                className="text-base font-semibold text-foreground"
                            >
                                Share {isTask ? 'Task' : 'Project'} with Operations
                            </h2>
                            <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">
                                Adds this {isTask ? 'task' : 'project'} to the Operations Manager&apos;s live
                                monitoring board. The original record is never changed.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={form.processing}
                        aria-label="Close"
                        className="rounded-lg p-1.5 text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    >
                        <X className="size-4" />
                    </button>
                </div>

                {/* Body */}
                <div className="space-y-5 px-6 py-5">
                    {/* Live Snapshot Card */}
                    <div className="rounded-xl border border-border/80 bg-muted/35 p-4 space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1 rounded-md bg-background px-2 py-0.5 font-mono text-[11px] font-medium text-muted-foreground ring-1 ring-border">
                                    {isTask ? target.taskNumber : target.projectNumber}
                                </span>
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-0.5 text-[11px] font-semibold text-primary">
                                    <span className="size-1.5 rounded-full bg-primary" />
                                    {target.statusLabel}
                                </span>
                                {!isTask && target.progressPercent !== null && (
                                    <span className="text-xs font-medium text-muted-foreground">
                                        {target.progressPercent}% done
                                    </span>
                                )}
                            </div>
                            {target.unit && (
                                <span className="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground">
                                    <Building2 className="size-3.5" />
                                    {target.unit}
                                </span>
                            )}
                        </div>

                        <p className="text-sm font-semibold leading-snug text-foreground break-words">
                            {target.title}
                        </p>

                        <div className="flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-border/60 pt-2.5 text-xs text-muted-foreground">
                            <div className="flex items-center gap-2">
                                <span className="inline-flex size-6 items-center justify-center rounded-full bg-primary/15 text-[10px] font-bold text-primary">
                                    {initials(workerName)}
                                </span>
                                <span>
                                    {isTask ? 'Working on it:' : 'Lead / Owner:'}{' '}
                                    <strong className="font-semibold text-foreground">
                                        {workerName ?? 'Unassigned'}
                                    </strong>
                                </span>
                            </div>

                            {target.dueDate && (
                                <span className="inline-flex items-center gap-1.5">
                                    <Calendar className="size-3.5" />
                                    {isTask ? 'Due' : 'Target'}{' '}
                                    <strong className="font-medium text-foreground">{target.dueDate}</strong>
                                </span>
                            )}
                        </div>
                    </div>

                    {form.errors.task_id && (
                        <div className="rounded-lg border border-destructive/30 bg-destructive/10 px-3.5 py-2.5 text-xs font-medium text-destructive">
                            {form.errors.task_id}
                        </div>
                    )}

                    {/* Step 1: Two Clear, Spacious, Wrapping Choice Cards */}
                    {!customizeMode ? (
                        <div className="space-y-3">
                            <p className="text-xs font-medium text-muted-foreground">
                                How would you like to send it?
                            </p>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <button
                                    type="button"
                                    onClick={sendAsIs}
                                    disabled={form.processing}
                                    className="group flex flex-col items-start gap-2 rounded-xl border-2 border-primary/80 bg-primary/5 p-4 text-left transition hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-none disabled:opacity-60"
                                >
                                    <div className="flex w-full items-center justify-between gap-2">
                                        <span className="inline-flex size-8 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                                            <Send className="size-4" />
                                        </span>
                                        <span className="rounded-full bg-primary/15 px-2 py-0.5 text-[10px] font-semibold text-primary">
                                            1 click
                                        </span>
                                    </div>
                                    <div className="space-y-1">
                                        <div className="text-sm font-semibold text-foreground">
                                            {form.processing ? 'Sending...' : 'Send as-is'}
                                        </div>
                                        <p className="whitespace-normal break-words text-xs leading-relaxed text-muted-foreground">
                                            Share immediately with its current title, assignee, and live status.
                                        </p>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => setCustomizeMode(true)}
                                    disabled={form.processing}
                                    className="group flex flex-col items-start gap-2 rounded-xl border border-border bg-background p-4 text-left transition hover:border-primary/50 hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-none disabled:opacity-60"
                                >
                                    <div className="flex w-full items-center justify-between gap-2">
                                        <span className="inline-flex size-8 items-center justify-center rounded-lg bg-muted text-foreground group-hover:bg-primary/10 group-hover:text-primary">
                                            <Edit3 className="size-4" />
                                        </span>
                                        <span className="text-[10px] font-medium text-muted-foreground">
                                            Optional
                                        </span>
                                    </div>
                                    <div className="space-y-1">
                                        <div className="text-sm font-semibold text-foreground">
                                            Edit or add a note
                                        </div>
                                        <p className="whitespace-normal break-words text-xs leading-relaxed text-muted-foreground">
                                            Rephrase the headline or add brief context for the Operations Manager.
                                        </p>
                                    </div>
                                </button>
                            </div>
                        </div>
                    ) : (
                        /* Step 2: Optional Edit / Note Form */
                        <form onSubmit={submitCustomized} className="space-y-4">
                            <FormField
                                label="Headline for Operations Manager"
                                htmlFor="ops_curated_title"
                                hint={`Your edit only shows on the Ops board — the original ${isTask ? 'task' : 'project'} stays untouched.`}
                                error={form.errors.curated_title}
                            >
                                <Input
                                    id="ops_curated_title"
                                    value={form.data.curated_title}
                                    onChange={(e) => form.setData('curated_title', e.target.value)}
                                    placeholder={target.title}
                                />
                            </FormField>

                            <FormField
                                label="Quick note (optional)"
                                htmlFor="ops_summary"
                                error={form.errors.summary}
                            >
                                <Textarea
                                    id="ops_summary"
                                    rows={3}
                                    value={form.data.summary}
                                    onChange={(e) => form.setData('summary', e.target.value)}
                                    placeholder="e.g., Waiting on client sign-off — please keep an eye on this."
                                />
                            </FormField>

                            <div className="space-y-1.5">
                                <span className="text-xs font-medium text-foreground">Attention level</span>
                                <div className="grid grid-cols-3 gap-2">
                                    {(
                                        [
                                            { key: 'normal', label: 'Normal' },
                                            { key: 'high', label: 'High' },
                                            { key: 'critical', label: 'Urgent' },
                                        ] as const
                                    ).map((item) => (
                                        <button
                                            key={item.key}
                                            type="button"
                                            onClick={() => form.setData('urgency', item.key)}
                                            className={`flex items-center justify-center gap-1.5 rounded-lg border py-2 text-xs font-medium transition ${
                                                form.data.urgency === item.key
                                                    ? 'border-primary bg-primary/10 text-primary'
                                                    : 'border-border bg-background text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            {form.data.urgency === item.key && (
                                                <CheckCircle2 className="size-3.5" />
                                            )}
                                            {item.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="flex items-center justify-between gap-2 border-t border-border/80 pt-4">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setCustomizeMode(false)}
                                    disabled={form.processing}
                                >
                                    <ArrowLeft className="mr-1 size-3.5" />
                                    Back
                                </Button>
                                <Button type="submit" disabled={form.processing}>
                                    <Send className="mr-1.5 size-3.5" />
                                    {form.processing ? 'Sharing...' : 'Share with Ops'}
                                </Button>
                            </div>
                        </form>
                    )}
                </div>

                {!customizeMode && (
                    <div className="flex justify-end border-t border-border/80 bg-muted/20 px-6 py-3.5">
                        <Button type="button" variant="outline" size="sm" onClick={onClose}>
                            Cancel
                        </Button>
                    </div>
                )}
            </div>
        </div>
    );
}
