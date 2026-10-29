import { useChatRealtime } from '@/lib/use-chat-realtime';
import { Link, usePage } from '@inertiajs/react';
import { Archive, ArrowLeft, Bell, BellOff, FileText, Hash, Link2, MessageSquare, Paperclip, Pencil, Plus, Reply, Search, Send, Trash2, Users, X } from 'lucide-react';
import { type ChangeEvent, Fragment, type FormEvent, type ReactNode, useCallback, useEffect, useRef, useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import { initialsOf } from '@/components/common/detail-header';
import { Avatar, AvatarFallback } from '@/components/shadcn/avatar';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { cn } from '@/lib/utils';
import AppLayout from '../../layouts/app-layout';


type Conversation = {
    id: number;
    type: string;
    title: string;
    last_message_at: string | null;
    unread: number;
    muted?: boolean;
    can_manage_members?: boolean;
    can_rename?: boolean;
    can_archive?: boolean;
    can_restore?: boolean;
    archived?: boolean;
};

type ConversationHit = {
    conversation_id: number;
    conversation_title: string;
    conversation_type: string | null;
    last_message_at: string | null;
};

/** A link inside a message: a card when the viewer may see the record, otherwise a bare placeholder. */
type RecordCard = {
    id: number;
    available: boolean;
    label?: string;
    type?: RecordType;
    number?: string | null;
    title?: string;
    status?: string | null;
    url?: string;
};

/** A file sent in a message. `url` is the access-checked download route; the storage path is never sent to the browser. */
type Attachment = {
    id: number;
    name: string;
    size: number;
    mime_type: string | null;
    url: string;
};

type Message = {
    id: number;
    user_id: number;
    author: string | null;
    body: string;
    parent_message_id: number | null;
    created_at: string | null;
    edited_at?: string | null;
    mentioned_user_ids?: number[];
    links?: RecordCard[];
    attachments?: Attachment[];
};

type RecordType = 'project' | 'task' | 'ticket';

type RecordHit = {
    type: RecordType;
    id: number;
    number: string | null;
    title: string;
    status: string | null;
};

type Person = { id: number; name: string };

type SearchHit = {
    message_id: number;
    conversation_id: number;
    conversation_title: string;
    conversation_type: string | null;
    author: string | null;
    snippet: string;
    matched_file: string | null;
    created_at: string | null;
};
type GroupMember = { id: number; name: string; is_creator: boolean };

type GroupDetails = {
    id: number;
    name: string;
    member_count: number;
    can_manage_members: boolean;
    can_rename?: boolean;
    can_archive?: boolean;
    members: GroupMember[];
};

type ApiResult<T> = {
    ok: boolean;
    status: number;
    data: T | null;
    errors?: Record<string, string[]>;
    raw?: Record<string, unknown>;
};

const RECORD_TYPES: { key: RecordType; label: string }[] = [
    { key: 'project', label: 'Projects' },
    { key: 'task', label: 'Tasks' },
    { key: 'ticket', label: 'Tickets' },
];

const MAX_LINKS = 5;

// Same limits as config/chat.php. The server is the real check; these only give an early, friendly answer.
const MAX_FILES = 5;
const MAX_FILE_BYTES = 5120 * 1024;
const FILE_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'];
const FILE_ACCEPT = FILE_EXTENSIONS.map((e) => `.${e}`).join(',');

function formatSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function api<T>(url: string, method = 'GET', body?: unknown): Promise<ApiResult<T>> {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    let json: { data?: T; errors?: Record<string, string[]> } & Record<string, unknown> = {};

    try {
        json = await response.json();
    } catch {
        json = {};
    }

    return {
        ok: response.ok,
        status: response.status,
        data: (json.data ?? (json as unknown as T)) as T | null,
        errors: json.errors,
        raw: json,
    };
}

/** Sends a multipart request (files). No Content-Type header: the browser adds it with the boundary. */
async function apiForm<T>(url: string, form: FormData): Promise<ApiResult<T>> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: form,
    });

    let json: { data?: T; errors?: Record<string, string[]> } & Record<string, unknown> = {};

    try {
        json = await response.json();
    } catch {
        json = {};
    }

    return {
        ok: response.ok,
        status: response.status,
        data: (json.data ?? (json as unknown as T)) as T | null,
        errors: json.errors,
    };
}

function formatTime(iso: string | null): string {
    if (!iso) {
        return '';
    }

    return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

function daysAgo(iso: string): number {
    const date = new Date(iso);
    const now = new Date();

    return Math.round((new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime() - new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime()) / 86400000);
}

/** Right-hand time in the conversation list: a clock time today, then Yesterday, a weekday, or a short date. */
function listTime(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const days = daysAgo(iso);

    if (days <= 0) {
        return formatTime(iso);
    }

    if (days === 1) {
        return 'Yesterday';
    }

    return days < 7 ? new Date(iso).toLocaleDateString([], { weekday: 'short' }) : new Date(iso).toLocaleDateString([], { month: 'short', day: 'numeric' });
}

function dayKey(iso: string | null): string {
    return iso ? new Date(iso).toDateString() : '';
}

function dayLabel(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const days = daysAgo(iso);

    if (days <= 0) {
        return 'Today';
    }

    return days === 1 ? 'Yesterday' : new Date(iso).toLocaleDateString([], { weekday: 'long', month: 'short', day: 'numeric' });
}

function typeText(type: string): string {
    return type === 'channel' ? 'Channel' : type === 'group' ? 'Group' : 'Direct message';
}

function typeLabel(type: RecordType | undefined): string {
    return type ? type.charAt(0).toUpperCase() + type.slice(1) : 'Record';
}

/** Initials circle for people, a rounded square with an icon for groups and channels. */
function ConversationAvatar({ type, title, className }: { type: string; title: string; className?: string }) {
    if (type === 'group' || type === 'channel') {
        return (
            <span aria-hidden className={cn('grid size-10 shrink-0 place-items-center rounded-xl', type === 'group' ? 'bg-secondary text-primary' : 'bg-muted text-muted-foreground', className)}>
                {type === 'group' ? <Users className="size-5" /> : <Hash className="size-5" />}
            </span>
        );
    }

    return (
        <Avatar className={cn('size-10', className)}>
            <AvatarFallback className="text-[13px]">{initialsOf(title)}</AvatarFallback>
        </Avatar>
    );
}

function IconAction({ label, onClick, danger = false, children }: { label: string; onClick: () => void; danger?: boolean; children: ReactNode }) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-label={label}
            title={label}
            className={cn(
                'grid size-7 place-items-center rounded-full text-muted-foreground transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30 [&_svg]:size-4',
                danger ? 'hover:bg-red-50 hover:text-destructive' : 'hover:bg-secondary hover:text-primary',
            )}
        >
            {children}
        </button>
    );
}

function Chip({ children, onRemove, removeLabel, tone = 'primary' }: { children: ReactNode; onRemove: () => void; removeLabel: string; tone?: 'primary' | 'muted' }) {
    return (
        <span className={cn('inline-flex max-w-full items-center gap-1.5 rounded-full py-1 pr-1.5 pl-3 text-xs font-semibold', tone === 'primary' ? 'bg-secondary text-primary' : 'bg-muted text-foreground')}>
            <span className="truncate">{children}</span>
            <button type="button" onClick={onRemove} aria-label={removeLabel} className="grid size-4 shrink-0 place-items-center rounded-full hover:bg-black/10">
                <X className="size-3" />
            </button>
        </span>
    );
}

function ListLabel({ children }: { children: ReactNode }) {
    return <li className="px-5 pt-3 pb-1 text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">{children}</li>;
}

/** A link inside a message: a card when the viewer may see the record, otherwise a bare placeholder. */
function LinkCard({ card }: { card: RecordCard }) {
    if (!card.available || !card.url) {
        return <div className="rounded-[10px] border border-dashed border-input bg-card/70 px-3 py-2 text-xs text-muted-foreground italic">{card.label ?? 'A record you do not have access to'}</div>;
    }

    return (
        <Link href={card.url} className="block rounded-[10px] border border-border bg-background px-3.5 py-2.5 text-foreground transition-colors hover:bg-secondary/60">
            <div className="flex items-center justify-between gap-3">
                <span className="text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase">
                    {typeLabel(card.type)}
                    {card.number ? ` ${card.number}` : ''}
                </span>
                {card.status && (
                    <Badge variant="accent" className="h-5 text-[11px]">
                        {card.status}
                    </Badge>
                )}
            </div>
            <div className="mt-1 text-sm font-semibold">{card.title}</div>
        </Link>
    );
}

/** A file row inside a message. A plain link, not an Inertia visit: it downloads through the access-checked controller. */
function FileRow({ file }: { file: Attachment }) {
    const ext = file.name.includes('.') ? (file.name.split('.').pop() ?? '').toUpperCase() : '';

    return (
        <a href={file.url} download rel="noopener" className="flex items-center gap-3 rounded-[10px] border border-border bg-background px-3 py-2.5 text-foreground transition-colors hover:bg-secondary/60">
            <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-secondary text-primary">
                <FileText className="size-4" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block truncate text-[13px] font-semibold">{file.name}</span>
                <span className="block text-xs text-muted-foreground">
                    {ext ? `${ext} · ` : ''}
                    {formatSize(file.size)}
                </span>
            </span>
        </a>
    );
}

export default function ChatIndex() {
    const { auth } = usePage<{ auth: { user: { id: number } } }>().props;
    const me = auth.user.id;

    const [conversations, setConversations] = useState<Conversation[]>([]);
    const [activeId, setActiveId] = useState<number | null>(null);
    /** Keeps the open thread visible even if a slower list refresh has not caught up yet. */
    const [activeMeta, setActiveMeta] = useState<Conversation | null>(null);
    const [messages, setMessages] = useState<Message[]>([]);
    const [body, setBody] = useState('');
    const [replyTo, setReplyTo] = useState<Message | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [query, setQuery] = useState('');
    const [people, setPeople] = useState<Person[]>([]);
    const [searchTerm, setSearchTerm] = useState('');
    const [searchHits, setSearchHits] = useState<SearchHit[]>([]);
    const [conversationHits, setConversationHits] = useState<ConversationHit[]>([]);
    const [searchDone, setSearchDone] = useState(false);
    const [hasMoreBefore, setHasMoreBefore] = useState(false);
    const [loadingOlder, setLoadingOlder] = useState(false);
    const [opening, setOpening] = useState(false);
    const [focusMessageId, setFocusMessageId] = useState<number | null>(null);
    const [renameValue, setRenameValue] = useState('');
    const messageListRef = useRef<HTMLDivElement>(null);
    const conversationsLoadRef = useRef(0);

    const [sending, setSending] = useState(false);
    const [suggestions, setSuggestions] = useState<Person[]>([]);
    const [picked, setPicked] = useState<Record<number, string>>({});
    const mentionRef = useRef<{ start: number; end: number } | null>(null);
    // Group chats: the "new group" dialog and the members panel of the open group.
const [groupOpen, setGroupOpen] = useState(false);
const [groupName, setGroupName] = useState('');
const [groupQuery, setGroupQuery] = useState('');
const [groupResults, setGroupResults] = useState<Person[]>([]);
const [groupPicked, setGroupPicked] = useState<Person[]>([]);
const [groupError, setGroupError] = useState<string | null>(null);
const [groupSaving, setGroupSaving] = useState(false);
const [membersOpen, setMembersOpen] = useState(false);
const [details, setDetails] = useState<GroupDetails | null>(null);
const [addQuery, setAddQuery] = useState('');
const [addResults, setAddResults] = useState<Person[]>([]);
const [loadingPeople, setLoadingPeople] = useState(false);
const [loadingGroupResults, setLoadingGroupResults] = useState(false);
const [loadingAddResults, setLoadingAddResults] = useState(false);
const [archived, setArchived] = useState<Conversation[]>([]);
const [showArchived, setShowArchived] = useState(false);
const [editingId, setEditingId] = useState<number | null>(null);
const [editBody, setEditBody] = useState('');
    // Links to records: what is attached to the message being written, and the picker state.
    const [linked, setLinked] = useState<RecordHit[]>([]);
    const [pickerOpen, setPickerOpen] = useState(false);
    const [pickerType, setPickerType] = useState<RecordType>('project');
    const [pickerQuery, setPickerQuery] = useState('');
    const [pickerResults, setPickerResults] = useState<RecordHit[]>([]);

    // Files waiting to be sent with the message being written.
    const [files, setFiles] = useState<File[]>([]);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const activeRef = useRef<number | null>(null);
    const lastIdRef = useRef(0);
    const bottomRef = useRef<HTMLDivElement>(null);

    const loadConversations = useCallback(async (sync = false) => {
        const requestId = ++conversationsLoadRef.current;
        const result = await api<Conversation[]>(sync ? '/chat/conversations?sync=1' : '/chat/conversations');

        // Ignore older responses so a slow ?sync=1 cannot wipe a DM opened after the request started.
        if (requestId !== conversationsLoadRef.current) {
            return;
        }

        if (result.ok && Array.isArray(result.data)) {
            setConversations(result.data);
        }
    }, []);

    const loadArchived = useCallback(async () => {
        const result = await api<Conversation[]>('/chat/conversations?archived=1');

        if (result.ok && Array.isArray(result.data)) {
            setArchived(result.data);
        }
    }, []);

    const markRead = useCallback(async (id: number) => {
        await api(`/chat/${id}/read`, 'POST');
    }, []);

    const openConversation = useCallback(
        async (id: number, aroundMessageId?: number, seed?: Partial<Conversation>) => {
            activeRef.current = id;
            lastIdRef.current = 0;
            setOpening(true);
            setActiveId(id);
            setActiveMeta((current) => {
                if (seed) {
                    return {
                        id,
                        type: seed.type ?? current?.type ?? 'direct',
                        title: seed.title ?? current?.title ?? 'Conversation',
                        last_message_at: seed.last_message_at ?? current?.last_message_at ?? null,
                        unread: seed.unread ?? 0,
                        can_manage_members: seed.can_manage_members ?? current?.can_manage_members,
                        can_rename: seed.can_rename ?? current?.can_rename,
                        can_archive: seed.can_archive ?? current?.can_archive,
                    };
                }

                return current?.id === id ? current : { id, type: 'direct', title: 'Conversation', last_message_at: null, unread: 0 };
            });
            setMessages([]);
            setReplyTo(null);
            setLinked([]);
            setFiles([]);
            setPickerOpen(false);
            setError(null);
            setHasMoreBefore(false);
            setFocusMessageId(aroundMessageId ?? null);
            setSearchTerm('');
            setSearchHits([]);
            setConversationHits([]);
            setSearchDone(false);

            try {
                const url = aroundMessageId
                    ? `/chat/${id}/messages?around=${aroundMessageId}`
                    : `/chat/${id}/messages`;
                const result = await api<Message[]>(url);

                if (activeRef.current !== id) {
                    return;
                }

                if (!result.ok || !Array.isArray(result.data)) {
                    setError('You cannot open this conversation.');
                    return;
                }

                setMessages(result.data);
                setHasMoreBefore(Boolean(result.raw?.has_more_before));
                lastIdRef.current = result.data.length ? result.data[result.data.length - 1].id : 0;

                await markRead(id);
                await loadConversations();
            } finally {
                if (activeRef.current === id) {
                    setOpening(false);
                }
            }
        },
        [loadConversations, markRead],
    );

    const loadOlderMessages = useCallback(async () => {
        const id = activeRef.current;
        const oldest = messages[0]?.id;

        if (id === null || !oldest || loadingOlder || !hasMoreBefore) {
            return;
        }

        const list = messageListRef.current;
        const previousHeight = list?.scrollHeight ?? 0;
        setLoadingOlder(true);

        try {
            const result = await api<Message[]>(`/chat/${id}/messages?before=${oldest}`);

            if (!result.ok || !Array.isArray(result.data) || result.data.length === 0) {
                setHasMoreBefore(false);
                return;
            }

            setMessages((current) => {
                const known = new Set(current.map((m) => m.id));

                return [...result.data!.filter((m) => !known.has(m.id)), ...current];
            });
            setHasMoreBefore(Boolean(result.raw?.has_more_before));

            requestAnimationFrame(() => {
                if (list) {
                    list.scrollTop = list.scrollHeight - previousHeight;
                }
            });
        } finally {
            setLoadingOlder(false);
        }
    }, [hasMoreBefore, loadingOlder, messages]);

    // Fetch what is new in the open conversation and refresh the sidebar (order + unread).
    // Real-world behaviour: when X messages Y, Y's list updates without searching.
    const pollNowRef = useRef<(opts?: { syncChannels?: boolean }) => Promise<void>>(async () => {});
    const tickRef = useRef(0);
    const inFlightRef = useRef(false);

    pollNowRef.current = async (opts) => {
        if (inFlightRef.current) {
            return;
        }

        inFlightRef.current = true;

        try {
            tickRef.current += 1;
            const id = activeRef.current;

            if (id !== null) {
                const result = await api<Message[]>(`/chat/${id}/messages?after=${lastIdRef.current}`);

                if (result.status === 403) {
                    activeRef.current = null;
                    setActiveId(null);
                    setActiveMeta(null);
                    setError('You no longer have access to that conversation.');
                } else if (result.ok && Array.isArray(result.data) && result.data.length > 0) {
                    const fresh = result.data;

                    lastIdRef.current = fresh[fresh.length - 1].id;
                    setMessages((current) => {
                        const known = new Set(current.map((m) => m.id));

                        return [...current, ...fresh.filter((m) => !known.has(m.id))];
                    });
                    markRead(id);
                }
            }

            // Always refresh the list so new DMs / unread badges appear promptly.
            // Channel provisioning (?sync=1) stays rare — only on an explicit request.
            await loadConversations(Boolean(opts?.syncChannels));
        } finally {
            inFlightRef.current = false;
        }
    };

    // Real time (Reverb) when it is configured. The timer stays as a safety net: every 4s without the
    // socket, every 20s with it. Messages themselves are always read through /chat/{id}/messages.
    const realtime = useChatRealtime(activeId, () => {
        void pollNowRef.current();
    });

    useEffect(() => {
        void pollNowRef.current({ syncChannels: true });

        const timer = window.setInterval(() => {
            // Re-provision project/unit channels about once a minute; list refresh is every tick.
            void pollNowRef.current({ syncChannels: tickRef.current > 0 && tickRef.current % 15 === 0 });
        }, realtime ? 20000 : 4000);

        return () => window.clearInterval(timer);
    }, [realtime]);

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ block: 'end' });
    }, [messages]);

    // Open the conversation named in the address (links from mention notifications).
    useEffect(() => {
        const id = Number(new URLSearchParams(window.location.search).get('conversation'));

        if (id > 0) {
            openConversation(id);
        }
    }, [openConversation]);

    // Search people to start a chat with.
    useEffect(() => {
        if (query.trim().length < 2) {
            setPeople([]);
            setLoadingPeople(false);
            return;
        }

        setLoadingPeople(true);

        const timer = window.setTimeout(async () => {
            const result = await api<Person[]>(`/chat/people?q=${encodeURIComponent(query.trim())}`);

            setPeople(result.ok && Array.isArray(result.data) ? result.data : []);
            setLoadingPeople(false);
        }, 250);

        return () => {
            window.clearTimeout(timer);
            setLoadingPeople(false);
        };
    }, [query]);

    // Search conversation titles plus message text / file names.
    useEffect(() => {
        const term = searchTerm.trim();

        if (term.length < 2) {
            setSearchHits([]);
            setConversationHits([]);
            setSearchDone(false);
            return;
        }

        let cancelled = false;

        const timer = window.setTimeout(async () => {
            const result = await api<SearchHit[]>(`/chat/search?q=${encodeURIComponent(term)}`);

            if (cancelled) {
                return;
            }

            setSearchHits(result.ok && Array.isArray(result.data) ? result.data : []);
            setConversationHits(
                result.ok && Array.isArray(result.raw?.conversations)
                    ? (result.raw.conversations as ConversationHit[])
                    : [],
            );
            setSearchDone(true);
        }, 300);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [searchTerm]);

    useEffect(() => {
        if (focusMessageId === null) {
            return;
        }

        const node = document.getElementById(`chat-message-${focusMessageId}`);

        if (node) {
            node.scrollIntoView({ block: 'center' });
            const timer = window.setTimeout(() => setFocusMessageId(null), 2500);

            return () => window.clearTimeout(timer);
        }
    }, [focusMessageId, messages]);


// Close the members panel whenever another conversation is opened.
useEffect(() => {
    setMembersOpen(false);
    setDetails(null);
    setAddQuery('');
    setAddResults([]);
}, [activeId]);

// Search people to add to a new group.
useEffect(() => {
    if (!groupOpen || groupQuery.trim().length < 2) {
        setGroupResults([]);
        setLoadingGroupResults(false);
        return;
    }

    setLoadingGroupResults(true);

    const timer = window.setTimeout(async () => {
        const result = await api<Person[]>(`/chat/people?q=${encodeURIComponent(groupQuery.trim())}`);

        setGroupResults(result.ok && Array.isArray(result.data) ? result.data : []);
        setLoadingGroupResults(false);
    }, 250);

    return () => {
        window.clearTimeout(timer);
        setLoadingGroupResults(false);
    };
}, [groupOpen, groupQuery]);

// Search people to add to the open group (creator only). People already in the group are left out.
useEffect(() => {
    if (!membersOpen || !details?.can_manage_members || addQuery.trim().length < 2) {
        setAddResults([]);
        setLoadingAddResults(false);
        return;
    }

    const existing = new Set(details.members.map((m) => m.id));
    setLoadingAddResults(true);

    const timer = window.setTimeout(async () => {
        const result = await api<Person[]>(`/chat/people?q=${encodeURIComponent(addQuery.trim())}`);

        setAddResults(result.ok && Array.isArray(result.data) ? result.data.filter((p) => !existing.has(p.id)) : []);
        setLoadingAddResults(false);
    }, 250);

    return () => {
        window.clearTimeout(timer);
        setLoadingAddResults(false);
    };
}, [membersOpen, details, addQuery]);

const loadDetails = useCallback(async (id: number) => {
    const result = await api<GroupDetails>(`/chat/groups/${id}`);

    if (result.ok && result.data) {
        setDetails(result.data as GroupDetails);
        setRenameValue(result.data.name ?? '');
    } else {
        setDetails(null);
    }
}, []);

function toggleMembers() {
    const next = !membersOpen;

    setMembersOpen(next);

    if (next && activeId !== null) {
        loadDetails(activeId);
    }
}

function closeGroupForm() {
    setGroupOpen(false);
    setGroupName('');
    setGroupQuery('');
    setGroupResults([]);
    setGroupPicked([]);
    setGroupError(null);
}

function pickGroupMember(person: Person) {
    setGroupPicked((current) => (current.some((p) => p.id === person.id) ? current : [...current, person]));
    setGroupQuery('');
    setGroupResults([]);
}

async function createGroup(event: FormEvent) {
    event.preventDefault();

    if (groupSaving) {
        return;
    }

    setGroupSaving(true);
    setGroupError(null);

    const result = await api<{ id: number }>('/chat/groups', 'POST', {
        name: groupName.trim(),
        member_ids: groupPicked.map((p) => p.id),
    });

    setGroupSaving(false);

    const id = (result.data as unknown as { id?: number } | null)?.id;

    if (!result.ok || !id) {
        setGroupError(result.errors ? Object.values(result.errors)[0][0] : 'The group could not be created.');
        return;
    }

    closeGroupForm();
    await loadConversations();
    await openConversation(id);
}

async function addMember(person: Person) {
    if (activeId === null) {
        return;
    }

    const result = await api(`/chat/groups/${activeId}/members`, 'POST', { user_ids: [person.id] });

    if (!result.ok) {
        setError(result.errors ? Object.values(result.errors)[0][0] : 'That person could not be added.');
        return;
    }

    setAddQuery('');
    setAddResults([]);
    await loadDetails(activeId);
    await loadConversations();
}

/** The creator removes someone, or a member removes themselves (leaves). */
async function removeMember(member: GroupMember) {
    if (activeId === null) {
        return;
    }

    const result = await api(`/chat/groups/${activeId}/members/${member.id}`, 'DELETE');

    if (!result.ok) {
        setError('That person could not be removed.');
        return;
    }

    if (member.id === me) {
        activeRef.current = null;
        setActiveId(null);
        setActiveMeta(null);
        setMessages([]);
    } else {
        await loadDetails(activeId);
    }

    await loadConversations();
}

async function renameGroup() {
    if (activeId === null || renameValue.trim().length < 2) {
        return;
    }

    const name = renameValue.trim();
    const result = await api<{ name?: string }>(`/chat/groups/${activeId}`, 'PUT', { name });

    if (!result.ok) {
        setError(result.errors ? Object.values(result.errors)[0][0] : 'The group could not be renamed.');
        return;
    }

    const nextTitle = result.data?.name ?? name;
    setConversations((rows) => rows.map((row) => (row.id === activeId ? { ...row, title: nextTitle } : row)));
    setRenameValue(nextTitle);
    await loadDetails(activeId);
    await loadConversations();
}

async function archiveActive() {
    if (activeId === null || !window.confirm('Archive this conversation? It will become read-only and leave the list.')) {
        return;
    }

    const path = active?.type === 'group' ? `/chat/groups/${activeId}/archive` : `/chat/${activeId}/archive`;
    const result = await api(path, 'POST');

    if (!result.ok) {
        setError('The conversation could not be archived.');
        return;
    }

    activeRef.current = null;
    setActiveId(null);
    setActiveMeta(null);
    setMessages([]);
    setMembersOpen(false);
    await loadConversations();
    await loadArchived();
}

async function restoreConversation(row: Conversation) {
    const path = row.type === 'group' ? `/chat/groups/${row.id}/restore` : `/chat/${row.id}/restore`;
    const result = await api(path, 'POST');

    if (!result.ok) {
        setError('The conversation could not be restored.');
        return;
    }

    await loadArchived();
    await loadConversations();
    await openConversation(row.id, undefined, { id: row.id, type: row.type, title: row.title, unread: 0 });
}

async function toggleMute() {
    if (activeId === null || !active) {
        return;
    }

    const muted = Boolean(active.muted);
    const result = muted
        ? await api(`/chat/${activeId}/mute`, 'DELETE')
        : await api(`/chat/${activeId}/mute`, 'POST');

    if (!result.ok) {
        setError(muted ? 'Could not unmute this chat.' : 'Could not mute this chat.');
        return;
    }

    setConversations((rows) => rows.map((row) => (row.id === activeId ? { ...row, muted: !muted } : row)));
    setActiveMeta((current) => (current?.id === activeId ? { ...current, muted: !muted } : current));
}

async function saveEdit(messageId: number) {
    if (activeId === null) {
        return;
    }

    const body = editBody.trim();
    const result = await api<Message>(`/chat/${activeId}/messages/${messageId}`, 'PUT', { body });

    if (!result.ok || !result.data) {
        setError(result.errors ? Object.values(result.errors)[0][0] : 'The message could not be edited.');
        return;
    }

    setMessages((rows) => rows.map((row) => (row.id === messageId ? { ...row, ...result.data! } : row)));
    setEditingId(null);
    setEditBody('');
}

async function deleteMessage(messageId: number) {
    if (activeId === null || !window.confirm('Delete this message?')) {
        return;
    }

    const result = await api(`/chat/${activeId}/messages/${messageId}`, 'DELETE');

    if (!result.ok) {
        setError('The message could not be deleted.');
        return;
    }

    setMessages((rows) => rows.filter((row) => row.id !== messageId));
    if (editingId === messageId) {
        setEditingId(null);
        setEditBody('');
    }
}

    // Search records for the link picker. The server only returns records this person may see.
    useEffect(() => {
        if (!pickerOpen) {
            return;
        }

        const timer = window.setTimeout(async () => {
            const result = await api<RecordHit[]>(`/chat/records?type=${pickerType}&q=${encodeURIComponent(pickerQuery.trim())}`);

            setPickerResults(result.ok && Array.isArray(result.data) ? result.data : []);
        }, 250);

        return () => window.clearTimeout(timer);
    }, [pickerOpen, pickerType, pickerQuery]);

    function addLink(hit: RecordHit) {
        setLinked((current) => {
            if (current.length >= MAX_LINKS || current.some((l) => l.type === hit.type && l.id === hit.id)) {
                return current;
            }

            return [...current, hit];
        });
        setPickerOpen(false);
        setPickerQuery('');
    }

    function removeLink(hit: RecordHit) {
        setLinked((current) => current.filter((l) => !(l.type === hit.type && l.id === hit.id)));
    }

    function addFiles(event: ChangeEvent<HTMLInputElement>) {
        const picked = Array.from(event.target.files ?? []);

        // Let the same file be chosen again later.
        event.target.value = '';

        if (picked.length === 0) {
            return;
        }

        const problems: string[] = [];
        const accepted: File[] = [];

        for (const file of picked) {
            const extension = file.name.split('.').pop()?.toLowerCase() ?? '';

            if (!FILE_EXTENSIONS.includes(extension)) {
                problems.push(`${file.name}: that file type is not allowed.`);
            } else if (file.size > MAX_FILE_BYTES) {
                problems.push(`${file.name}: files must be ${formatSize(MAX_FILE_BYTES)} or smaller.`);
            } else {
                accepted.push(file);
            }
        }

        setFiles((current) => {
            const room = MAX_FILES - current.length;

            if (accepted.length > room) {
                problems.push(`You can attach up to ${MAX_FILES} files per message.`);
            }

            return [...current, ...accepted.slice(0, Math.max(room, 0))];
        });

        setError(problems.length > 0 ? problems[0] : null);
    }

    function removeFile(index: number) {
        setFiles((current) => current.filter((_, i) => i !== index));
    }

    async function startChat(person: Person) {
        setError(null);
        setOpening(true);

        try {
            const result = await api<{ id: number }>(`/chat/direct/${person.id}`, 'POST');
            const id = (result.data as unknown as { id?: number } | null)?.id;

            if (!result.ok || !id) {
                setError('You cannot start a chat with that person.');
                setOpening(false);
                return;
            }

            setQuery('');
            setPeople([]);
            setConversations((rows) => {
                if (rows.some((row) => row.id === id)) {
                    return rows;
                }

                return [
                    { id, type: 'direct', title: person.name, last_message_at: null, unread: 0 },
                    ...rows,
                ];
            });

            await openConversation(id, undefined, { id, type: 'direct', title: person.name, unread: 0 });
        } catch {
            setError('You cannot start a chat with that person.');
            setOpening(false);
        }
    }

    async function onBodyChange(event: ChangeEvent<HTMLTextAreaElement>) {
        const value = event.target.value;
        const caret = event.target.selectionStart ?? value.length;

        setBody(value);

        const match = /(?:^|\s)@([^\s@]{0,30})$/.exec(value.slice(0, caret));

        if (!match || activeRef.current === null) {
            mentionRef.current = null;
            setSuggestions([]);
            return;
        }

        mentionRef.current = { start: caret - match[1].length - 1, end: caret };

        const result = await api<Person[]>(`/chat/${activeRef.current}/members?q=${encodeURIComponent(match[1])}`);

        setSuggestions(result.ok && Array.isArray(result.data) ? result.data : []);
    }

    function pickMention(person: Person) {
        const range = mentionRef.current;

        if (!range) {
            return;
        }

        setBody((current) => `${current.slice(0, range.start)}@${person.name} ${current.slice(range.end)}`);
        setPicked((current) => ({ ...current, [person.id]: person.name }));
        setSuggestions([]);
        mentionRef.current = null;
    }

    async function send(event: FormEvent) {
        event.preventDefault();

        const id = activeRef.current;
        const text = body.trim();

        // A message needs words or at least one file.
        if (id === null || (text === '' && files.length === 0) || sending) {
            return;
        }

        setSending(true);
        setError(null);

        // Text, mentions, links and files travel together, so a message is never half-sent.
        const form = new FormData();

        if (text !== '') {
            form.append('body', text);
        }

        if (replyTo) {
            form.append('parent_message_id', String(replyTo.id));
        }

        Object.entries(picked)
            .filter(([, name]) => text.includes(`@${name}`))
            .forEach(([userId]) => form.append('mentions[]', userId));

        linked.forEach((l, i) => {
            form.append(`links[${i}][type]`, l.type);
            form.append(`links[${i}][id]`, String(l.id));
        });

        files.forEach((file) => form.append('files[]', file));

        const result = await apiForm<Message>(`/chat/${id}/messages`, form);

        setSending(false);

        if (result.ok && result.data) {
            const created = result.data as Message;

            lastIdRef.current = Math.max(lastIdRef.current, created.id);
            setMessages((current) => (current.some((m) => m.id === created.id) ? current : [...current, created]));
            setBody('');
            setReplyTo(null);
            setPicked({});
            setLinked([]);
            setFiles([]);
            setPickerOpen(false);
            setSuggestions([]);
            loadConversations();
        } else if (result.status === 403) {
            setError('You are not allowed to send messages here.');
        } else {
            setError(result.errors ? Object.values(result.errors)[0][0] : 'The message could not be sent.');
        }
    }

    const listed = conversations.find((c) => c.id === activeId) ?? null;
    const active =
        listed ??
        (activeId !== null && activeMeta?.id === activeId ? activeMeta : null) ??
        (activeId !== null ? { id: activeId, type: 'direct', title: 'Conversation', last_message_at: null, unread: 0 } : null);
    const byId = new Map(messages.map((m) => [m.id, m]));

    // Redesign-only UI state: the list filter and the "New message" dialog (they reuse query/people/startChat).
    const [filter, setFilter] = useState<'all' | 'direct' | 'group' | 'channel'>('all');
    const [newMessageOpen, setNewMessageOpen] = useState(false);
    const visibleConversations = conversations.filter((c) => filter === 'all' || c.type === filter);
    const searching = searchTerm.trim().length >= 2;

    function closeNewMessage() {
        setNewMessageOpen(false);
        setQuery('');
        setPeople([]);
    }

    function backToList() {
        activeRef.current = null;
        setActiveId(null);
        setActiveMeta(null);
        setMessages([]);
        setMembersOpen(false);
        setDetails(null);
        setReplyTo(null);
    }

    const rowClass = 'flex w-full items-center gap-3 rounded-[10px] px-3 py-2.5 text-left transition-colors disabled:opacity-60';

    return (
        <AccessShell
            title="Chat"
            description="Direct messages, groups, and the channels of your projects and units."
            actions={
                <>
                    <Button variant="outline" onClick={() => setGroupOpen(true)}>
                        <Users /> New group
                    </Button>
                    <Button onClick={() => setNewMessageOpen(true)}>
                        <Plus /> New message
                    </Button>
                </>
            }
        >
            <div className="flex h-[calc(100vh-16.5rem)] min-h-[34rem] overflow-hidden rounded-2xl border border-border bg-card shadow-xs">
                {/* Conversation list */}
                <aside className={cn('min-h-0 w-full flex-col border-border md:flex md:w-[340px] md:shrink-0 md:border-r', active !== null ? 'hidden' : 'flex')}>
                    <div className="space-y-3 p-4 pb-2">
                        <div className="relative">
                            <Search aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 size-[18px] -translate-y-1/2 text-muted-foreground" />
                            <Input value={searchTerm} onChange={(e) => setSearchTerm(e.target.value)} placeholder="Search chats, messages and files" aria-label="Search chats, messages and files" className="pl-10" />
                        </div>

                        {!searching && (
                            <div className="flex flex-wrap gap-2" role="tablist" aria-label="Filter conversations">
                                {(
                                    [
                                        ['all', 'All'],
                                        ['direct', 'Direct'],
                                        ['group', 'Groups'],
                                        ['channel', 'Channels'],
                                    ] as const
                                ).map(([key, label]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        role="tab"
                                        aria-selected={filter === key}
                                        onClick={() => setFilter(key)}
                                        className={cn('h-[30px] rounded-full px-3.5 text-[13px] font-semibold transition-colors', filter === key ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground hover:bg-secondary hover:text-secondary-foreground')}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    {searching ? (
                        <ul className="min-h-0 flex-1 overflow-y-auto px-2 pb-2">
                            {searchDone && conversationHits.length === 0 && searchHits.length === 0 && <li className="px-4 py-6 text-center text-sm text-muted-foreground">No chats or messages found.</li>}
                            {conversationHits.length > 0 && <ListLabel>Chats</ListLabel>}
                            {conversationHits.map((hit) => (
                                <li key={`c-${hit.conversation_id}`}>
                                    <button
                                        type="button"
                                        disabled={opening}
                                        onClick={() => {
                                            void openConversation(hit.conversation_id, undefined, {
                                                id: hit.conversation_id,
                                                type: hit.conversation_type ?? 'direct',
                                                title: hit.conversation_title,
                                                last_message_at: hit.last_message_at,
                                                unread: 0,
                                            });
                                        }}
                                        className={cn(rowClass, 'hover:bg-muted')}
                                    >
                                        <ConversationAvatar type={hit.conversation_type ?? 'direct'} title={hit.conversation_title} />
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-sm font-semibold">{hit.conversation_title}</span>
                                            <span className="block text-[12.5px] text-muted-foreground">{typeText(hit.conversation_type ?? 'direct')}</span>
                                        </span>
                                    </button>
                                </li>
                            ))}
                            {searchHits.length > 0 && <ListLabel>Messages</ListLabel>}
                            {searchHits.map((hit) => (
                                <li key={hit.message_id}>
                                    <button
                                        type="button"
                                        disabled={opening}
                                        onClick={() => {
                                            void openConversation(hit.conversation_id, hit.message_id, {
                                                id: hit.conversation_id,
                                                type: hit.conversation_type ?? 'direct',
                                                title: hit.conversation_title,
                                                unread: 0,
                                            });
                                        }}
                                        className={cn(rowClass, 'items-start hover:bg-muted')}
                                    >
                                        <span className="min-w-0 flex-1">
                                            <span className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                                <span className="truncate font-semibold text-foreground">{hit.conversation_title}</span>
                                                <span className="shrink-0">{hit.created_at ? new Date(hit.created_at).toLocaleDateString() : ''}</span>
                                            </span>
                                            <span className="mt-0.5 block text-xs text-muted-foreground">{hit.author ?? 'Someone'}</span>
                                            <span className="mt-1 block text-sm break-words">{hit.snippet || 'Sent an attachment'}</span>
                                            {hit.matched_file && (
                                                <span className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
                                                    <FileText className="size-3.5" />
                                                    <span className="truncate">{hit.matched_file}</span>
                                                </span>
                                            )}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <ul className="min-h-0 flex-1 overflow-y-auto px-2 pb-2">
                            <ListLabel>Recent</ListLabel>
                            {visibleConversations.length === 0 && (
                                <li className="px-4 py-6 text-center text-sm text-muted-foreground">{conversations.length === 0 ? 'No conversations yet. Use “New message” to start one.' : 'Nothing in this filter.'}</li>
                            )}
                            {visibleConversations.map((c) => {
                                const on = c.id === activeId;

                                return (
                                    <li key={c.id}>
                                        <button type="button" onClick={() => openConversation(c.id)} aria-current={on ? 'true' : undefined} className={cn(rowClass, on ? 'bg-secondary' : 'hover:bg-muted')}>
                                            <ConversationAvatar type={c.type} title={c.title} />
                                            <span className="min-w-0 flex-1">
                                                <span className={cn('block truncate text-sm', c.unread > 0 || on ? 'font-semibold' : 'font-medium')}>{c.title}</span>
                                                <span className="block truncate text-[12.5px] text-muted-foreground">
                                                    {typeText(c.type)}
                                                    {c.muted ? ' · Muted' : ''}
                                                </span>
                                            </span>
                                            <span className="flex shrink-0 flex-col items-end gap-1.5 self-stretch">
                                                <span className={cn('text-xs', c.unread > 0 && !c.muted ? 'font-semibold text-primary' : 'text-muted-foreground')}>{listTime(c.last_message_at)}</span>
                                                {c.unread > 0 && (
                                                    <span className={cn('grid h-5 min-w-5 place-items-center rounded-full px-1.5 text-[11px] font-bold text-white', c.muted ? 'bg-[#c4cee0]' : 'bg-primary')}>{c.unread}</span>
                                                )}
                                            </span>
                                        </button>
                                    </li>
                                );
                            })}
                            {showArchived && archived.length > 0 && (
                                <>
                                    <ListLabel>Archived</ListLabel>
                                    {archived.map((c) => (
                                        <li key={`a-${c.id}`} className="flex items-center gap-3 rounded-[10px] px-3 py-2.5">
                                            <ConversationAvatar type={c.type} title={c.title} className="opacity-60" />
                                            <span className="min-w-0 flex-1 truncate text-sm text-muted-foreground">{c.title}</span>
                                            {c.can_restore && (
                                                <Button variant="outline" size="sm" className="h-8" onClick={() => void restoreConversation(c)}>
                                                    Restore
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </>
                            )}
                            {showArchived && archived.length === 0 && <li className="px-4 py-3 text-xs text-muted-foreground">No archived chats you can restore.</li>}
                        </ul>
                    )}

                    <div className="border-t border-border p-3">
                        <button
                            type="button"
                            onClick={() => {
                                const next = !showArchived;
                                setShowArchived(next);
                                if (next) {
                                    void loadArchived();
                                }
                            }}
                            className="flex h-9 items-center gap-2 rounded-lg px-2 text-[13px] font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        >
                            <Archive className="size-4" />
                            {showArchived ? 'Hide archived' : 'Show archived'}
                        </button>
                    </div>
                </aside>

                {/* Thread */}
                <section className={cn('relative min-w-0 flex-1 flex-col md:flex', active === null ? 'hidden' : 'flex')}>
                    {active === null ? (
                        <div className="flex flex-1 flex-col items-center justify-center gap-3 p-6 text-center">
                            <span className="grid size-14 place-items-center rounded-full bg-secondary text-primary">
                                <MessageSquare className="size-6" />
                            </span>
                            <p className="text-base font-bold tracking-tight">{opening ? 'Opening conversation…' : 'Select a conversation'}</p>
                            <p className="max-w-xs text-sm text-muted-foreground">{error ?? 'Pick a chat from the list, or start a new message or group.'}</p>
                        </div>
                    ) : (
                        <div className="flex min-h-0 flex-1">
                            <div className="flex min-w-0 flex-1 flex-col">
                                <header className="flex h-[72px] shrink-0 items-center gap-3 border-b border-border px-4 sm:px-6">
                                    <Button variant="ghost" size="icon" className="-ml-2 size-9 md:hidden" onClick={backToList} aria-label="Back to conversations">
                                        <ArrowLeft />
                                    </Button>
                                    <ConversationAvatar type={active.type} title={active.title} />
                                    <div className="min-w-0 flex-1">
                                        <h2 className="truncate text-base font-bold tracking-tight">{active.title}</h2>
                                        <p className="text-[13px] text-muted-foreground">
                                            {active.type === 'group' && details && details.id === active.id ? `${details.member_count} members` : typeText(active.type)}
                                            {active.muted ? ' · Muted' : ''}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        <Button variant="outline" size="icon" className="size-9" onClick={() => void toggleMute()} aria-label={active.muted ? 'Unmute' : 'Mute'} title={active.muted ? 'Unmute' : 'Mute'}>
                                            {active.muted ? <BellOff className="text-primary" /> : <Bell className="text-muted-foreground" />}
                                        </Button>
                                        {active.type === 'group' && (
                                            <Button
                                                variant="outline"
                                                size="icon"
                                                className={cn('size-9', membersOpen && 'border-secondary bg-secondary')}
                                                onClick={toggleMembers}
                                                aria-pressed={membersOpen}
                                                aria-label={membersOpen ? 'Hide members' : 'Members'}
                                                title={membersOpen ? 'Hide members' : 'Members'}
                                            >
                                                <Users className={membersOpen ? 'text-primary' : 'text-muted-foreground'} />
                                            </Button>
                                        )}
                                        {active.can_archive && (
                                            <Button variant="outline" size="icon" className="size-9 hover:bg-red-50 hover:text-destructive" onClick={() => void archiveActive()} aria-label="Archive" title="Archive">
                                                <Archive className="text-muted-foreground" />
                                            </Button>
                                        )}
                                    </div>
                                </header>

                                <div ref={messageListRef} className="min-h-0 flex-1 space-y-3 overflow-y-auto bg-[#f8fbff] px-4 py-5 sm:px-6">
                                    {opening && messages.length === 0 && <p className="py-6 text-center text-sm text-muted-foreground">Loading messages…</p>}
                                    {hasMoreBefore && (
                                        <div className="flex justify-center">
                                            <Button variant="outline" size="sm" className="h-8 rounded-full" onClick={() => void loadOlderMessages()} disabled={loadingOlder}>
                                                {loadingOlder ? 'Loading…' : 'Load older messages'}
                                            </Button>
                                        </div>
                                    )}
                                    {messages.map((m, index) => {
                                        const mine = m.user_id === me;
                                        const parent = m.parent_message_id ? byId.get(m.parent_message_id) : null;
                                        const mentionsMe = (m.mentioned_user_ids ?? []).includes(me);
                                        const previous = messages[index - 1];
                                        const newDay = !previous || dayKey(previous.created_at) !== dayKey(m.created_at);
                                        const grouped = !!previous && !newDay && previous.user_id === m.user_id;
                                        const editing = editingId === m.id;

                                        return (
                                            <Fragment key={m.id}>
                                                {newDay && (
                                                    <div className="flex justify-center py-1">
                                                        <span className="rounded-full bg-[#e6edf7] px-3.5 py-1 text-xs font-semibold text-muted-foreground">{dayLabel(m.created_at)}</span>
                                                    </div>
                                                )}
                                                <div
                                                    id={`chat-message-${m.id}`}
                                                    className={cn(
                                                        'group/msg relative flex scroll-mt-8 items-start gap-2.5',
                                                        mine ? 'justify-end' : 'justify-start',
                                                        grouped && '-mt-1.5',
                                                        focusMessageId === m.id && 'rounded-2xl ring-2 ring-amber-400 ring-offset-2',
                                                    )}
                                                >
                                                    {!mine &&
                                                        (grouped ? (
                                                            <span className="w-8 shrink-0" />
                                                        ) : (
                                                            <Avatar className="size-8">
                                                                <AvatarFallback className="text-[11px]">{initialsOf(m.author)}</AvatarFallback>
                                                            </Avatar>
                                                        ))}

                                                    <div className={cn('flex max-w-[78%] min-w-0 flex-col sm:max-w-[75%]', mine ? 'items-end' : 'items-start')}>
                                                        {!mine && !grouped && active.type !== 'direct' && <span className="mb-1 px-1 text-[12.5px] font-semibold text-primary">{m.author}</span>}

                                                        <div className="relative max-w-full">
                                                            <div
                                                                className={cn(
                                                                    'rounded-2xl px-4 py-2.5 text-sm',
                                                                    mine ? 'rounded-br-md bg-primary text-primary-foreground' : 'rounded-bl-md border border-border bg-card text-foreground',
                                                                    mentionsMe && !mine && 'border-amber-400 ring-2 ring-amber-400',
                                                                )}
                                                            >
                                                                {m.parent_message_id && (
                                                                    <div className={cn('mb-2 rounded-lg border-l-[3px] px-2.5 py-1.5 text-xs', mine ? 'border-white bg-white/15 text-white/90' : 'border-primary bg-secondary/60 text-muted-foreground')}>
                                                                        {parent ? (
                                                                            <>
                                                                                <span className={cn('block font-semibold', mine ? 'text-white' : 'text-primary')}>{parent.author ?? 'Someone'}</span>
                                                                                <span className="block truncate">{parent.body.slice(0, 80)}</span>
                                                                            </>
                                                                        ) : (
                                                                            'Earlier message'
                                                                        )}
                                                                    </div>
                                                                )}
                                                                {editing ? (
                                                                    <div className="min-w-[16rem] space-y-2">
                                                                        <textarea
                                                                            value={editBody}
                                                                            onChange={(e) => setEditBody(e.target.value)}
                                                                            rows={3}
                                                                            className="w-full resize-none rounded-lg border border-input bg-card px-3 py-2 text-sm text-foreground outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/20"
                                                                        />
                                                                        <div className="flex justify-end gap-2">
                                                                            <Button
                                                                                type="button"
                                                                                variant="secondary"
                                                                                size="sm"
                                                                                className="h-8"
                                                                                onClick={() => {
                                                                                    setEditingId(null);
                                                                                    setEditBody('');
                                                                                }}
                                                                            >
                                                                                Cancel
                                                                            </Button>
                                                                            <Button type="button" size="sm" className="h-8 bg-white text-primary hover:bg-white/90" onClick={() => void saveEdit(m.id)}>
                                                                                Save
                                                                            </Button>
                                                                        </div>
                                                                    </div>
                                                                ) : (
                                                                    <>
                                                                        {m.body !== '' && <div className="break-words whitespace-pre-wrap">{m.body}</div>}
                                                                        {(m.attachments ?? []).length > 0 && (
                                                                            <div className={cn('space-y-2', m.body !== '' && 'mt-2.5')}>
                                                                                {(m.attachments ?? []).map((file) => (
                                                                                    <FileRow key={file.id} file={file} />
                                                                                ))}
                                                                            </div>
                                                                        )}
                                                                        {(m.links ?? []).length > 0 && (
                                                                            <div className="mt-2.5 space-y-2">
                                                                                {(m.links ?? []).map((card) => (
                                                                                    <LinkCard key={card.id} card={card} />
                                                                                ))}
                                                                            </div>
                                                                        )}
                                                                    </>
                                                                )}
                                                            </div>

                                                            {!editing && (
                                                                <div
                                                                    className={cn(
                                                                        'absolute -top-4 z-10 hidden items-center gap-0.5 rounded-full border border-border bg-card p-1 shadow-sm group-focus-within/msg:flex group-hover/msg:flex',
                                                                        mine ? 'right-2' : 'left-2',
                                                                    )}
                                                                >
                                                                    <IconAction label="Reply" onClick={() => setReplyTo(m)}>
                                                                        <Reply />
                                                                    </IconAction>
                                                                    {mine && (
                                                                        <>
                                                                            <IconAction
                                                                                label="Edit"
                                                                                onClick={() => {
                                                                                    setEditingId(m.id);
                                                                                    setEditBody(m.body);
                                                                                }}
                                                                            >
                                                                                <Pencil />
                                                                            </IconAction>
                                                                            <IconAction label="Delete" danger onClick={() => void deleteMessage(m.id)}>
                                                                                <Trash2 />
                                                                            </IconAction>
                                                                        </>
                                                                    )}
                                                                </div>
                                                            )}
                                                        </div>

                                                        <span className="mt-1 px-1 text-[11px] text-muted-foreground">
                                                            {formatTime(m.created_at)}
                                                            {m.edited_at ? ' · edited' : ''}
                                                        </span>
                                                    </div>
                                                </div>
                                            </Fragment>
                                        );
                                    })}
                                    <div ref={bottomRef} />
                                </div>

                                <form onSubmit={send} className="shrink-0 space-y-2.5 border-t border-border bg-card p-4">
                                    {suggestions.length > 0 && (
                                        <ul className="max-h-40 overflow-y-auto rounded-xl border border-border bg-popover p-1 text-sm shadow-md">
                                            {suggestions.map((person) => (
                                                <li key={person.id}>
                                                    <button type="button" onClick={() => pickMention(person)} className="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left hover:bg-secondary">
                                                        <Avatar className="size-6">
                                                            <AvatarFallback className="text-[10px]">{initialsOf(person.name)}</AvatarFallback>
                                                        </Avatar>
                                                        @{person.name}
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {replyTo && (
                                        <div className="flex items-center gap-3 rounded-lg border-l-[3px] border-primary bg-secondary/60 py-1.5 pr-2 pl-3 text-xs">
                                            <span className="min-w-0 flex-1">
                                                <span className="block font-semibold text-primary">Replying to {replyTo.author ?? 'message'}</span>
                                                <span className="block truncate text-muted-foreground">{replyTo.body.slice(0, 80)}</span>
                                            </span>
                                            <button type="button" onClick={() => setReplyTo(null)} aria-label="Cancel reply" className="grid size-6 place-items-center rounded-full text-muted-foreground hover:bg-white">
                                                <X className="size-3.5" />
                                            </button>
                                        </div>
                                    )}
                                    {(linked.length > 0 || files.length > 0) && (
                                        <div className="flex flex-wrap gap-2">
                                            {linked.map((l) => (
                                                <Chip key={`${l.type}:${l.id}`} onRemove={() => removeLink(l)} removeLabel={`Remove link to ${l.title}`}>
                                                    {typeLabel(l.type)}
                                                    {l.number ? ` ${l.number}` : ''}: {l.title}
                                                </Chip>
                                            ))}
                                            {files.map((file, index) => (
                                                <Chip key={`${file.name}:${file.size}:${index}`} tone="muted" onRemove={() => removeFile(index)} removeLabel={`Remove ${file.name}`}>
                                                    {file.name} · {formatSize(file.size)}
                                                </Chip>
                                            ))}
                                        </div>
                                    )}
                                    {pickerOpen && (
                                        <div className="rounded-xl border border-border bg-popover p-3 text-sm shadow-md">
                                            <div className="mb-2.5 flex items-center gap-2">
                                                {RECORD_TYPES.map((t) => (
                                                    <button
                                                        key={t.key}
                                                        type="button"
                                                        onClick={() => setPickerType(t.key)}
                                                        className={cn('h-7 rounded-full px-3 text-xs font-semibold transition-colors', pickerType === t.key ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground hover:bg-secondary hover:text-secondary-foreground')}
                                                    >
                                                        {t.label}
                                                    </button>
                                                ))}
                                                <button type="button" onClick={() => setPickerOpen(false)} aria-label="Close record picker" className="ml-auto grid size-7 place-items-center rounded-full text-muted-foreground hover:bg-secondary">
                                                    <X className="size-4" />
                                                </button>
                                            </div>
                                            <Input value={pickerQuery} onChange={(e) => setPickerQuery(e.target.value)} placeholder="Search by number or title" className="mb-2 h-10" />
                                            <ul className="max-h-40 overflow-y-auto">
                                                {pickerResults.length === 0 && <li className="px-2 py-2 text-xs text-muted-foreground">Nothing found.</li>}
                                                {pickerResults.map((hit) => (
                                                    <li key={`${hit.type}:${hit.id}`}>
                                                        <button type="button" onClick={() => addLink(hit)} className="flex w-full items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-left hover:bg-secondary">
                                                            <span className="truncate">
                                                                {hit.number ? <span className="font-semibold">{hit.number} · </span> : null}
                                                                {hit.title}
                                                            </span>
                                                            {hit.status && <span className="shrink-0 text-xs text-muted-foreground">{hit.status}</span>}
                                                        </button>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}
                                    {error && (
                                        <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-xs font-medium text-destructive">
                                            {error}
                                        </p>
                                    )}
                                    <div className="flex items-end gap-1 rounded-xl border border-input bg-card p-2 transition focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/20">
                                        <input ref={fileInputRef} type="file" multiple accept={FILE_ACCEPT} onChange={addFiles} className="hidden" />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-9 text-muted-foreground"
                                            onClick={() => fileInputRef.current?.click()}
                                            disabled={files.length >= MAX_FILES}
                                            aria-label="Attach files"
                                            title={files.length >= MAX_FILES ? `Up to ${MAX_FILES} files per message` : 'Attach files'}
                                        >
                                            <Paperclip />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-9 text-muted-foreground"
                                            onClick={() => setPickerOpen((open) => !open)}
                                            disabled={linked.length >= MAX_LINKS}
                                            aria-label="Link record"
                                            title={linked.length >= MAX_LINKS ? `Up to ${MAX_LINKS} links per message` : 'Link a project, task or ticket'}
                                        >
                                            <Link2 />
                                        </Button>
                                        <textarea
                                            value={body}
                                            onChange={onBodyChange}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter' && !e.shiftKey) {
                                                    e.preventDefault();
                                                    send(e);
                                                }
                                            }}
                                            rows={1}
                                            maxLength={5000}
                                            aria-label="Message"
                                            placeholder="Write a message… (Shift+Enter for a new line)"
                                            className="max-h-32 min-h-9 min-w-0 flex-1 resize-none bg-transparent px-2 py-2 text-sm outline-none placeholder:text-muted-foreground"
                                        />
                                        <Button type="submit" className="h-10" disabled={sending || (body.trim() === '' && files.length === 0)}>
                                            <Send /> Send
                                        </Button>
                                    </div>
                                </form>
                            </div>

                            {/* Group details */}
                            {membersOpen && active.type === 'group' && (
                                <aside className="absolute inset-0 z-20 flex min-h-0 flex-col bg-card lg:static lg:inset-auto lg:w-[300px] lg:shrink-0 lg:border-l lg:border-border">
                                    <div className="flex h-[72px] shrink-0 items-center justify-between border-b border-border px-5">
                                        <h2 className="text-base font-bold tracking-tight">Group details</h2>
                                        <Button variant="ghost" size="icon" className="size-8 text-muted-foreground" onClick={toggleMembers} aria-label="Close group details">
                                            <X />
                                        </Button>
                                    </div>

                                    {!details ? (
                                        <p className="p-5 text-sm text-muted-foreground">Loading members…</p>
                                    ) : (
                                        <div className="flex min-h-0 flex-1 flex-col">
                                            <div className="min-h-0 flex-1 space-y-5 overflow-y-auto p-5">
                                                {(details.can_rename || active.can_rename) && (
                                                    <form
                                                        className="space-y-1.5"
                                                        onSubmit={(event) => {
                                                            event.preventDefault();
                                                            void renameGroup();
                                                        }}
                                                    >
                                                        <label htmlFor="group-name" className="text-xs font-semibold text-muted-foreground">
                                                            Group name
                                                        </label>
                                                        <div className="flex gap-2">
                                                            <Input id="group-name" value={renameValue} onChange={(e) => setRenameValue(e.target.value)} className="h-10 min-w-0 flex-1" />
                                                            <Button type="submit" variant="outline" className="h-10 px-3">
                                                                Rename
                                                            </Button>
                                                        </div>
                                                    </form>
                                                )}

                                                <div>
                                                    <p className="mb-2 text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">{details.member_count} members</p>
                                                    <ul className="space-y-0.5">
                                                        {details.members.map((member) => (
                                                            <li key={member.id} className="flex items-center gap-3 rounded-lg py-1.5">
                                                                <Avatar className="size-8">
                                                                    <AvatarFallback className="text-[11px]">{initialsOf(member.name)}</AvatarFallback>
                                                                </Avatar>
                                                                <span className="min-w-0 flex-1 truncate text-sm font-medium">
                                                                    {member.name}
                                                                    {member.id === me && <span className="font-normal text-muted-foreground"> · you</span>}
                                                                </span>
                                                                {member.is_creator && (
                                                                    <Badge dot={false} className="h-5 text-[11px]">
                                                                        Creator
                                                                    </Badge>
                                                                )}
                                                                {!member.is_creator && (member.id === me || details.can_manage_members) && (
                                                                    <button type="button" onClick={() => removeMember(member)} className="shrink-0 rounded-md px-1.5 py-1 text-xs font-semibold text-destructive hover:bg-red-50">
                                                                        {member.id === me ? 'Leave' : 'Remove'}
                                                                    </button>
                                                                )}
                                                            </li>
                                                        ))}
                                                    </ul>
                                                </div>

                                                {details.can_manage_members && (
                                                    <div className="relative">
                                                        <Plus aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                                        <Input value={addQuery} onChange={(e) => setAddQuery(e.target.value)} placeholder="Add a person" aria-label="Add a person" className="h-10 pl-9" />
                                                        {loadingAddResults && <p className="mt-2 text-xs text-muted-foreground">Loading…</p>}
                                                        {!loadingAddResults && addResults.length === 0 && addQuery.trim().length >= 2 && <p className="mt-2 text-xs text-muted-foreground">No people found.</p>}
                                                        {addResults.length > 0 && (
                                                            <ul className="absolute top-full right-0 left-0 z-10 mt-1 max-h-48 overflow-y-auto rounded-xl border border-border bg-popover p-1 shadow-md">
                                                                {addResults.map((person) => (
                                                                    <li key={person.id}>
                                                                        <button type="button" onClick={() => addMember(person)} className="w-full rounded-lg px-2.5 py-2 text-left text-sm hover:bg-secondary">
                                                                            {person.name}
                                                                        </button>
                                                                    </li>
                                                                ))}
                                                            </ul>
                                                        )}
                                                    </div>
                                                )}
                                            </div>

                                            {active.can_archive && (
                                                <div className="shrink-0 border-t border-border p-4">
                                                    <Button variant="outline" className="w-full border-red-200 text-destructive hover:bg-red-50 hover:text-destructive" onClick={() => void archiveActive()}>
                                                        <Archive /> Archive group
                                                    </Button>
                                                </div>
                                            )}
                                        </div>
                                    )}
                                </aside>
                            )}
                        </div>
                    )}
                </section>
            </div>

            {/* New message */}
            <Dialog open={newMessageOpen} onOpenChange={(open) => !open && closeNewMessage()}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>New message</DialogTitle>
                        <DialogDescription>Find a person to start a direct conversation.</DialogDescription>
                    </DialogHeader>
                    <div className="relative">
                        <Search aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 size-[18px] -translate-y-1/2 text-muted-foreground" />
                        <Input autoFocus value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Find a person (type at least 2 letters)" aria-label="Find a person" className="pl-10" disabled={opening} />
                    </div>
                    {error && (
                        <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-xs font-medium text-destructive">
                            {error}
                        </p>
                    )}
                    {loadingPeople && <p className="text-sm text-muted-foreground">Loading…</p>}
                    {!loadingPeople && people.length === 0 && query.trim().length >= 2 && <p className="text-sm text-muted-foreground">No people found.</p>}
                    {people.length > 0 && (
                        <ul className="max-h-64 overflow-y-auto">
                            {people.map((person) => (
                                <li key={person.id}>
                                    <button
                                        type="button"
                                        disabled={opening}
                                        onClick={async () => {
                                            await startChat(person);
                                            setNewMessageOpen(false);
                                        }}
                                        className="flex w-full items-center gap-3 rounded-[10px] px-2.5 py-2 text-left text-sm font-medium transition-colors hover:bg-secondary disabled:opacity-60"
                                    >
                                        <Avatar className="size-8">
                                            <AvatarFallback className="text-[11px]">{initialsOf(person.name)}</AvatarFallback>
                                        </Avatar>
                                        {person.name}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </DialogContent>
            </Dialog>

            {/* New group */}
            <Dialog open={groupOpen} onOpenChange={(open) => !open && closeGroupForm()}>
                <DialogContent className="sm:max-w-md">
                    <form onSubmit={createGroup} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>New group</DialogTitle>
                            <DialogDescription>Name the group and add the people who should be in it.</DialogDescription>
                        </DialogHeader>
                        <div className="space-y-1.5">
                            <label htmlFor="new-group-name" className="text-xs font-semibold text-muted-foreground">
                                Group name
                            </label>
                            <Input id="new-group-name" value={groupName} onChange={(e) => setGroupName(e.target.value)} maxLength={120} placeholder="e.g. Site Visit Team" />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="new-group-people" className="text-xs font-semibold text-muted-foreground">
                                People
                            </label>
                            <div className="relative">
                                <Input id="new-group-people" value={groupQuery} onChange={(e) => setGroupQuery(e.target.value)} placeholder="Add people (type at least 2 letters)" />
                                {loadingGroupResults && <p className="mt-2 text-xs text-muted-foreground">Loading…</p>}
                                {!loadingGroupResults && groupResults.length === 0 && groupQuery.trim().length >= 2 && <p className="mt-2 text-xs text-muted-foreground">No people found.</p>}
                                {groupResults.length > 0 && (
                                    <ul className="absolute top-full right-0 left-0 z-10 mt-1 max-h-48 overflow-y-auto rounded-xl border border-border bg-popover p-1 shadow-md">
                                        {groupResults.map((person) => (
                                            <li key={person.id}>
                                                <button type="button" onClick={() => pickGroupMember(person)} className="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left text-sm hover:bg-secondary">
                                                    <Avatar className="size-6">
                                                        <AvatarFallback className="text-[10px]">{initialsOf(person.name)}</AvatarFallback>
                                                    </Avatar>
                                                    {person.name}
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </div>
                        {groupPicked.length > 0 && (
                            <div className="flex flex-wrap gap-2">
                                {groupPicked.map((person) => (
                                    <Chip key={person.id} onRemove={() => setGroupPicked((current) => current.filter((p) => p.id !== person.id))} removeLabel={`Remove ${person.name}`}>
                                        {person.name}
                                    </Chip>
                                ))}
                            </div>
                        )}
                        {groupError && (
                            <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-xs font-medium text-destructive">
                                {groupError}
                            </p>
                        )}
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={closeGroupForm}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={groupSaving || groupName.trim().length < 2 || groupPicked.length === 0}>
                                Create group
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}

ChatIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
