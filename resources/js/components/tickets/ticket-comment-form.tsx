import { useForm } from '@inertiajs/react';
import { Lock, MessageSquare, Send } from 'lucide-react';
import { type FormEvent } from 'react';
import { Button } from '../shadcn/button';
import { Textarea } from '../shadcn/textarea';

type Props = {
    endpoint: string;
    onSuccess?: () => void;
    compact?: boolean;
};

export default function TicketCommentForm({ endpoint, onSuccess, compact = false }: Props) {
    const form = useForm<{
        body: string;
        visibility: 'public' | 'internal';
    }>({
        body: '',
        visibility: 'public',
    });

    const isInternal = form.data.visibility === 'internal';

    function submit(e: FormEvent) {
        e.preventDefault();
        if (!form.data.body.trim()) {
            return;
        }

        form.post(endpoint, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('body');
                onSuccess?.();
            },
        });
    }

    return (
        <form
            onSubmit={submit}
            className={`space-y-3 rounded-xl border p-3 transition-colors ${
                isInternal ? 'border-amber-300 bg-amber-50/50' : 'border-border bg-card'
            }`}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="inline-flex rounded-lg border border-border bg-muted/50 p-0.5 text-xs">
                    <button
                        type="button"
                        onClick={() => form.setData('visibility', 'public')}
                        className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 font-semibold transition-colors ${
                            !isInternal ? 'bg-background text-foreground shadow-2xs' : 'text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        <MessageSquare className="size-3.5" />
                        Public Reply
                    </button>
                    <button
                        type="button"
                        onClick={() => form.setData('visibility', 'internal')}
                        className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 font-semibold transition-colors ${
                            isInternal ? 'bg-amber-500 text-white shadow-2xs' : 'text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        <Lock className="size-3.5" />
                        Internal Note
                    </button>
                </div>

                {isInternal && (
                    <span className="text-[11px] font-medium text-amber-800">
                        Staff only · Use @Name to mention teammates · Does not count as customer response
                    </span>
                )}
            </div>

            <Textarea
                rows={compact ? 2 : 3}
                placeholder={
                    isInternal
                        ? 'Write an internal note for teammates (e.g. @Jane Doe please check logs)...'
                        : 'Write a public reply...'
                }
                value={form.data.body}
                onChange={(e) => form.setData('body', e.target.value)}
                className={isInternal ? 'border-amber-200 bg-white' : ''}
                required
            />

            {form.errors.body && <p className="text-xs text-destructive">{form.errors.body}</p>}

            <div className="flex justify-end">
                <Button
                    type="submit"
                    size="sm"
                    disabled={form.processing || !form.data.body.trim()}
                    className={isInternal ? 'bg-amber-600 text-white hover:bg-amber-700' : ''}
                >
                    <Send className="mr-1.5 size-3.5" />
                    {isInternal ? 'Save Internal Note' : 'Post Reply'}
                </Button>
            </div>
        </form>
    );
}
