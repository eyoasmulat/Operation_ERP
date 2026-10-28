import { useChatRealtime } from '@/lib/use-chat-realtime';
import { Head, Link, usePage } from '@inertiajs/react';
import { type ChangeEvent, type FormEvent, type ReactNode, useCallback, useEffect, useRef, useState } from 'react';
import PageHeader from '../../components/common/page-header';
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

function typeLabel(type: RecordType | undefined): string {
    return type ? type.charAt(0).toUpperCase() + type.slice(1) : 'Record';
}

function LinkCard({ card }: { card: RecordCard }) {
    if (!card.available || !card.url) {
        return (
            <div className="rounded-md border border-dashed border-slate-300 bg-white/70 px-3 py-2 text-xs italic text-slate-500">
                {card.label ?? 'A record you do not have access to'}
            </div>
        );
    }

    return (
        <Link href={card.url} className="block rounded-md border border-slate-200 bg-white px-3 py-2 text-xs text-slate-900 hover:bg-slate-50">
            <div className="flex items-center justify-between gap-3">
                <span className="font-medium uppercase tracking-wide text-slate-500">
                    {typeLabel(card.type)}
                    {card.number ? ` ${card.number}` : ''}
                </span>
                {card.status && <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-600">{card.status}</span>}
            </div>
            <div className="mt-0.5 text-sm font-medium">{card.title}</div>
        </Link>
    );
}

/** A file row inside a message. A plain link, not an Inertia visit: it downloads through the access-checked controller. */
function FileRow({ file }: { file: Attachment }) {
    return (
        <a
            href={file.url}
            download
            rel="noopener"
            className="flex items-center justify-between gap-3 rounded-md border border-slate-200 bg-white px-3 py-2 text-xs text-slate-900 hover:bg-slate-50"
        >
            <span className="truncate font-medium">{file.name}</span>
            <span className="shrink-0 text-slate-500">{formatSize(file.size)}</span>
        </a>
    );
}

export default function ChatIndex() {
    const { auth } = usePage<{ auth: { user: { id: number }; permissions?: string[] } }>().props;
    const me = auth.user.id;
    const canManageChannels = (auth.permissions ?? []).includes('chat.manage');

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
const [archived, setArchived] = useState<Conversation[]>([]);
const [showArchived, setShowArchived] = useState(false);
const [editingId, setEditingId] = useState<number | null>(null);
const [editBody, setEditBody] = useState('');
const [channelOpen, setChannelOpen] = useState(false);
const [channelName, setChannelName] = useState('');
const [channelProjectId, setChannelProjectId] = useState('');
const [channelUnitId, setChannelUnitId] = useState('');
const [channelError, setChannelError] = useState<string | null>(null);
const [channelSaving, setChannelSaving] = useState(false);
const [channelOptions, setChannelOptions] = useState<{ projects: { id: number; name: string }[]; units: { id: number; name: string }[] }>({
    projects: [],
    units: [],
});
const [channelOptionsLoading, setChannelOptionsLoading] = useState(false);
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
            return;
        }

        const timer = window.setTimeout(async () => {
            const result = await api<Person[]>(`/chat/people?q=${encodeURIComponent(query.trim())}`);

            setPeople(result.ok && Array.isArray(result.data) ? result.data : []);
        }, 250);

        return () => window.clearTimeout(timer);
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
        return;
    }

    const timer = window.setTimeout(async () => {
        const result = await api<Person[]>(`/chat/people?q=${encodeURIComponent(groupQuery.trim())}`);

        setGroupResults(result.ok && Array.isArray(result.data) ? result.data : []);
    }, 250);

    return () => window.clearTimeout(timer);
}, [groupOpen, groupQuery]);

// Search people to add to the open group (creator only). People already in the group are left out.
useEffect(() => {
    if (!membersOpen || !details?.can_manage_members || addQuery.trim().length < 2) {
        setAddResults([]);
        return;
    }

    const existing = new Set(details.members.map((m) => m.id));

    const timer = window.setTimeout(async () => {
        const result = await api<Person[]>(`/chat/people?q=${encodeURIComponent(addQuery.trim())}`);

        setAddResults(result.ok && Array.isArray(result.data) ? result.data.filter((p) => !existing.has(p.id)) : []);
    }, 250);

    return () => window.clearTimeout(timer);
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

async function createChannel(event: FormEvent) {
    event.preventDefault();

    if (channelSaving) {
        return;
    }

    setChannelSaving(true);
    setChannelError(null);

    const payload: Record<string, unknown> = { name: channelName.trim() || null };
    if (channelProjectId.trim() !== '') {
        payload.project_id = Number(channelProjectId);
    } else if (channelUnitId.trim() !== '') {
        payload.organizational_unit_id = Number(channelUnitId);
    }

    const result = await api<{ id: number; name?: string }>('/chat/channels', 'POST', payload);
    setChannelSaving(false);

    const id = (result.data as unknown as { id?: number } | null)?.id;

    if (!result.ok || !id) {
        setChannelError(result.errors ? Object.values(result.errors)[0][0] : 'The channel could not be created.');
        return;
    }

    setChannelOpen(false);
    setChannelName('');
    setChannelProjectId('');
    setChannelUnitId('');
    await loadConversations();
    await openConversation(id, undefined, {
        id,
        type: 'channel',
        title: (result.data as { name?: string } | null)?.name ?? (channelName.trim() || 'Channel'),
        unread: 0,
    });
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

    return (
        <>
            <Head title="Chat" />
            <PageHeader title="Chat" description="Direct messages, groups, and the channels of your projects and units." />

            <div className="grid h-[calc(100vh-14rem)] min-h-[28rem] grid-cols-1 overflow-hidden rounded-lg border border-slate-200 bg-white md:grid-cols-[18rem_1fr]">
                <aside className="flex min-h-0 flex-col border-b border-slate-200 md:border-b-0 md:border-r">
                    <div className="relative z-20 border-b border-slate-200 p-3">
                        <input
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder="Find a person to message"
                            className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                            disabled={opening}
                        />
                        {people.length > 0 && (
                            <ul className="absolute left-3 right-3 top-full z-30 mt-1 overflow-hidden rounded-md border border-slate-200 bg-white shadow-lg">
                                {people.map((person) => (
                                    <li key={person.id}>
                                        <button
                                            type="button"
                                            onClick={() => void startChat(person)}
                                            disabled={opening}
                                            className="w-full px-3 py-2 text-left text-sm hover:bg-slate-50 disabled:opacity-60"
                                        >
                                            {person.name}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

<div className="space-y-2 border-b border-slate-200 p-3">
    <button
        type="button"
        onClick={() => setGroupOpen(true)}
        className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50"
    >
        + New group
    </button>
    {canManageChannels && (
        <button
            type="button"
            onClick={() => {
                setChannelOpen(true);
                setChannelError(null);
                setChannelOptionsLoading(true);
                void api<{ projects: { id: number; name: string }[]; units: { id: number; name: string }[] }>('/chat/channels/options').then((result) => {
                    setChannelOptionsLoading(false);
                    const payload = result.data ?? (result.raw?.data as { projects?: { id: number; name: string }[]; units?: { id: number; name: string }[] } | undefined);
                    if (result.ok && payload) {
                        setChannelOptions({
                            projects: Array.isArray(payload.projects) ? payload.projects : [],
                            units: Array.isArray(payload.units) ? payload.units : [],
                        });
                    } else {
                        setChannelOptions({ projects: [], units: [] });
                        setChannelError(
                            result.status === 403
                                ? 'You need the “Create and archive channels” permission.'
                                : 'Could not load projects and units you can use.',
                        );
                    }
                });
            }}
            className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50"
        >
            + New channel
        </button>
    )}
    <button
        type="button"
        onClick={() => {
            const next = !showArchived;
            setShowArchived(next);
            if (next) {
                void loadArchived();
            }
        }}
        className="w-full text-left text-xs text-slate-500 underline"
    >
        {showArchived ? 'Hide archived' : 'Show archived'}
    </button>
</div>
                   <div className="border-b border-slate-200 p-3">
    <input
        value={searchTerm}
        onChange={(e) => setSearchTerm(e.target.value)}
        placeholder="Search chats, messages and files"
        className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
    />
</div>

{searchTerm.trim().length >= 2 ? (
    <ul className="min-h-0 flex-1 divide-y divide-slate-100 overflow-y-auto">
        {searchDone && conversationHits.length === 0 && searchHits.length === 0 && (
            <li className="p-4 text-sm text-slate-500">No chats or messages found.</li>
        )}
        {conversationHits.length > 0 && (
            <li className="bg-slate-50 px-4 py-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Chats</li>
        )}
        {conversationHits.map((hit) => (
            <li key={`c-${hit.conversation_id}`}>
                <button
                    type="button"
                    onClick={() => {
                        void openConversation(hit.conversation_id, undefined, {
                            id: hit.conversation_id,
                            type: hit.conversation_type ?? 'direct',
                            title: hit.conversation_title,
                            last_message_at: hit.last_message_at,
                            unread: 0,
                        });
                    }}
                    disabled={opening}
                    className="block w-full px-4 py-3 text-left text-sm hover:bg-slate-50 disabled:opacity-60"
                >
                    <span className="block truncate font-medium text-slate-900">
                        {hit.conversation_type === 'channel' ? '# ' : hit.conversation_type === 'group' ? '👥 ' : ''}
                        {hit.conversation_title}
                    </span>
                </button>
            </li>
        ))}
        {searchHits.length > 0 && (
            <li className="bg-slate-50 px-4 py-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Messages</li>
        )}
        {searchHits.map((hit) => (
            <li key={hit.message_id}>
                <button
                    type="button"
                    onClick={() => {
                        void openConversation(hit.conversation_id, hit.message_id, {
                            id: hit.conversation_id,
                            type: hit.conversation_type ?? 'direct',
                            title: hit.conversation_title,
                            unread: 0,
                        });
                    }}
                    disabled={opening}
                    className="block w-full px-4 py-3 text-left text-sm hover:bg-slate-50 disabled:opacity-60"
                >
                    <span className="block truncate text-xs font-medium text-slate-500">
                        {hit.conversation_type === 'channel' ? '# ' : ''}
                        {hit.conversation_title}
                    </span>
                    <span className="block text-xs text-slate-400">
                        {hit.author ?? 'Someone'}
                        {hit.created_at ? ` · ${new Date(hit.created_at).toLocaleDateString()}` : ''}
                    </span>
                    <span className="mt-1 block break-words text-slate-900">{hit.snippet || 'Sent an attachment'}</span>
                    {hit.matched_file && <span className="mt-1 block truncate text-xs text-slate-500">File: {hit.matched_file}</span>}
                </button>
            </li>
        ))}
    </ul>
) : (
    <ul className="min-h-0 flex-1 overflow-y-auto">
                        {conversations.length === 0 && (
                            <li className="p-4 text-sm text-slate-500">No conversations yet. Search for a person above.</li>
                        )}
                        {conversations.map((c) => (
                            <li key={c.id}>
                                <button
                                    type="button"
                                    onClick={() => openConversation(c.id)}
                                    className={`flex w-full items-center justify-between gap-2 px-4 py-3 text-left text-sm hover:bg-slate-50 ${
                                        c.id === activeId ? 'bg-slate-100 font-medium' : ''
                                    }`}
                                >
                                    <span className="truncate">
                                        {c.type === 'channel' ? '# ' : c.type === 'group' ? '👥 ' : ''}
                                        {c.title}
                                        {c.muted ? ' (muted)' : ''}
                                    </span>
                                    {c.unread > 0 && (
                                        <span className="shrink-0 rounded-full bg-brand-teal px-2 py-0.5 text-xs font-medium text-white">
                                            {c.unread}
                                        </span>
                                    )}
                                </button>
                            </li>
                        ))}
                        {showArchived && archived.length > 0 && (
                            <>
                                <li className="bg-slate-50 px-4 py-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    Archived
                                </li>
                                {archived.map((c) => (
                                    <li key={`a-${c.id}`} className="flex items-center justify-between gap-2 px-4 py-3 text-sm">
                                        <span className="truncate text-slate-600">
                                            {c.type === 'channel' ? '# ' : c.type === 'group' ? '👥 ' : ''}
                                            {c.title}
                                        </span>
                                        {c.can_restore && (
                                            <button
                                                type="button"
                                                onClick={() => void restoreConversation(c)}
                                                className="shrink-0 text-xs underline"
                                            >
                                                Restore
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </>
                        )}
                        {showArchived && archived.length === 0 && (
                            <li className="px-4 py-3 text-xs text-slate-500">No archived chats you can restore.</li>
                        )}
                     </ul>
                    )}
                </aside>

                <section className="flex min-h-0 flex-col">
                    {active === null ? (
                        <div className="flex flex-1 items-center justify-center p-6 text-sm text-slate-500">
                            {opening ? 'Opening conversation…' : (error ?? 'Select a conversation or start a new one.')}
                        </div>
                    ) : (
                        <>
                            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 text-sm font-medium">
                                <span className="min-w-0 truncate">
                                    {active.type === 'channel' ? '# ' : active.type === 'group' ? '👥 ' : ''}
                                    {active.title}
                                </span>
                                <div className="flex shrink-0 flex-wrap items-center gap-3">
                                    <button type="button" onClick={() => void toggleMute()} className="text-xs font-normal underline">
                                        {active.muted ? 'Unmute' : 'Mute'}
                                    </button>
                                    {active.can_archive && (
                                        <button type="button" onClick={() => void archiveActive()} className="text-xs font-normal text-red-600 underline">
                                            Archive
                                        </button>
                                    )}
                                    {active.type === 'group' && (
                                        <button type="button" onClick={toggleMembers} className="text-xs font-normal underline">
                                            {membersOpen ? 'Hide members' : 'Members'}
                                        </button>
                                    )}
                                </div>
                            </header>

{membersOpen && details && (
    <div className="border-b border-slate-200 bg-slate-50 px-4 py-3 text-sm">
        {(details.can_rename || active.can_rename) && (
            <form
                className="mb-3 flex flex-wrap items-end gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    void renameGroup();
                }}
            >
                <label className="min-w-[12rem] flex-1 text-xs text-slate-600">
                    Group name
                    <input
                        value={renameValue}
                        onChange={(e) => setRenameValue(e.target.value)}
                        className="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm font-normal text-slate-900"
                    />
                </label>
                <button type="submit" className="rounded-md bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800">
                    Rename
                </button>
            </form>
        )}
        <p className="mb-2 text-xs text-slate-500">{details.member_count} members</p>
        <ul className="space-y-1">
            {details.members.map((member) => (
                <li key={member.id} className="flex items-center justify-between gap-3">
                    <span className="truncate">
                        {member.name}
                        {member.is_creator ? ' (creator)' : ''}
                        {member.id === me ? ' (you)' : ''}
                    </span>
                    {!member.is_creator && (member.id === me || details.can_manage_members) && (
                        <button type="button" onClick={() => removeMember(member)} className="shrink-0 text-xs underline">
                            {member.id === me ? 'Leave' : 'Remove'}
                        </button>
                    )}
                </li>
            ))}
        </ul>
        {details.can_manage_members && (
            <div className="relative mt-3">
                <input
                    value={addQuery}
                    onChange={(e) => setAddQuery(e.target.value)}
                    placeholder="Add a person"
                    className="w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm"
                />
                {addResults.length > 0 && (
                    <ul className="absolute left-0 right-0 top-full z-10 mt-1 overflow-hidden rounded-md border border-slate-200 bg-white shadow">
                        {addResults.map((person) => (
                            <li key={person.id}>
                                <button
                                    type="button"
                                    onClick={() => addMember(person)}
                                    className="w-full px-3 py-2 text-left text-sm hover:bg-slate-50"
                                >
                                    {person.name}
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        )}
    </div>
)}

                            <div ref={messageListRef} className="min-h-0 flex-1 space-y-3 overflow-y-auto px-4 py-3">
                                {opening && messages.length === 0 && (
                                    <p className="py-6 text-center text-sm text-slate-500">Loading messages…</p>
                                )}
                                {hasMoreBefore && (
                                    <div className="flex justify-center">
                                        <button
                                            type="button"
                                            onClick={() => void loadOlderMessages()}
                                            disabled={loadingOlder}
                                            className="rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50 disabled:opacity-60"
                                        >
                                            {loadingOlder ? 'Loading…' : 'Load older messages'}
                                        </button>
                                    </div>
                                )}
                                {messages.map((m) => {
                                    const mine = m.user_id === me;
                                    const parent = m.parent_message_id ? byId.get(m.parent_message_id) : null;
                                    const mentionsMe = (m.mentioned_user_ids ?? []).includes(me);

                                    return (
                                        <div
                                            key={m.id}
                                            id={`chat-message-${m.id}`}
                                            className={`flex scroll-mt-8 ${mine ? 'justify-end' : 'justify-start'} ${focusMessageId === m.id ? 'rounded-lg ring-2 ring-amber-400 ring-offset-2' : ''}`}
                                        >
                                            <div
                                                className={`max-w-[75%] rounded-lg px-3 py-2 text-sm ${
                                                    (mine ? 'bg-brand-teal text-white' : 'bg-slate-100 text-slate-900') + (mentionsMe ? ' ring-2 ring-amber-400' : '')
                                                }`}
                                            >
                                                {!mine && <div className="mb-0.5 text-xs font-medium opacity-70">{m.author}</div>}
                                                {m.parent_message_id && (
                                                    <div className="mb-1 border-l-2 border-current pl-2 text-xs opacity-70">
                                                        {parent ? `${parent.author ?? 'Someone'}: ${parent.body.slice(0, 80)}` : 'Earlier message'}
                                                    </div>
                                                )}
                                                {editingId === m.id ? (
                                                    <div className="space-y-2">
                                                        <textarea
                                                            value={editBody}
                                                            onChange={(e) => setEditBody(e.target.value)}
                                                            rows={3}
                                                            className="w-full rounded-md border border-slate-300 px-2 py-1 text-sm text-slate-900"
                                                        />
                                                        <div className="flex gap-2 text-[11px]">
                                                            <button type="button" onClick={() => void saveEdit(m.id)} className="underline">
                                                                Save
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    setEditingId(null);
                                                                    setEditBody('');
                                                                }}
                                                                className="underline"
                                                            >
                                                                Cancel
                                                            </button>
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <>
                                                        {m.body !== '' && <div className="whitespace-pre-wrap break-words">{m.body}</div>}
                                                        {(m.attachments ?? []).length > 0 && (
                                                            <div className={`${m.body !== '' ? 'mt-2 ' : ''}space-y-1.5`}>
                                                                {(m.attachments ?? []).map((file) => (
                                                                    <FileRow key={file.id} file={file} />
                                                                ))}
                                                            </div>
                                                        )}
                                                        {(m.links ?? []).length > 0 && (
                                                            <div className="mt-2 space-y-1.5">
                                                                {(m.links ?? []).map((card) => (
                                                                    <LinkCard key={card.id} card={card} />
                                                                ))}
                                                            </div>
                                                        )}
                                                    </>
                                                )}
                                                <div className="mt-1 flex flex-wrap items-center justify-between gap-3 text-[11px] opacity-70">
                                                    <span>
                                                        {formatTime(m.created_at)}
                                                        {m.edited_at ? ' · edited' : ''}
                                                    </span>
                                                    <span className="flex gap-2">
                                                        {mine && editingId !== m.id && (
                                                            <>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => {
                                                                        setEditingId(m.id);
                                                                        setEditBody(m.body);
                                                                    }}
                                                                    className="underline"
                                                                >
                                                                    Edit
                                                                </button>
                                                                <button type="button" onClick={() => void deleteMessage(m.id)} className="underline">
                                                                    Delete
                                                                </button>
                                                            </>
                                                        )}
                                                        <button type="button" onClick={() => setReplyTo(m)} className="underline">
                                                            Reply
                                                        </button>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                                <div ref={bottomRef} />
                            </div>

                            <form onSubmit={send} className="border-t border-slate-200 p-3">
                                {suggestions.length > 0 && (
                                    <ul className="mb-2 max-h-40 overflow-y-auto rounded-md border border-slate-200 bg-white text-sm shadow">
                                        {suggestions.map((person) => (
                                            <li key={person.id}>
                                                <button
                                                    type="button"
                                                    onClick={() => pickMention(person)}
                                                    className="w-full px-3 py-2 text-left hover:bg-slate-50"
                                                >
                                                    @{person.name}
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {replyTo && (
                                    <div className="mb-2 flex items-center justify-between rounded bg-slate-50 px-3 py-1 text-xs text-slate-600">
                                        <span className="truncate">
                                            Replying to {replyTo.author ?? 'message'}: {replyTo.body.slice(0, 80)}
                                        </span>
                                        <button type="button" onClick={() => setReplyTo(null)} className="ml-3 underline">
                                            Cancel
                                        </button>
                                    </div>
                                )}
                                {linked.length > 0 && (
                                    <div className="mb-2 flex flex-wrap gap-1.5">
                                        {linked.map((l) => (
                                            <span
                                                key={`${l.type}:${l.id}`}
                                                className="inline-flex max-w-full items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-700"
                                            >
                                                <span className="truncate">
                                                    {typeLabel(l.type)}
                                                    {l.number ? ` ${l.number}` : ''}: {l.title}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => removeLink(l)}
                                                    aria-label={`Remove link to ${l.title}`}
                                                    className="text-slate-500 hover:text-slate-900"
                                                >
                                                    ×
                                                </button>
                                            </span>
                                        ))}
                                    </div>
                                )}
                                {files.length > 0 && (
                                    <div className="mb-2 flex flex-wrap gap-1.5">
                                        {files.map((file, index) => (
                                            <span
                                                key={`${file.name}:${file.size}:${index}`}
                                                className="inline-flex max-w-full items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-700"
                                            >
                                                <span className="truncate">
                                                    {file.name} · {formatSize(file.size)}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => removeFile(index)}
                                                    aria-label={`Remove ${file.name}`}
                                                    className="text-slate-500 hover:text-slate-900"
                                                >
                                                    ×
                                                </button>
                                            </span>
                                        ))}
                                    </div>
                                )}
                                {pickerOpen && (
                                    <div className="mb-2 rounded-md border border-slate-200 bg-white p-2 text-sm shadow">
                                        <div className="mb-2 flex items-center gap-1">
                                            {RECORD_TYPES.map((t) => (
                                                <button
                                                    key={t.key}
                                                    type="button"
                                                    onClick={() => setPickerType(t.key)}
                                                    className={`rounded px-2.5 py-1 text-xs ${
                                                        pickerType === t.key ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                                                    }`}
                                                >
                                                    {t.label}
                                                </button>
                                            ))}
                                            <button type="button" onClick={() => setPickerOpen(false)} className="ml-auto text-xs underline">
                                                Close
                                            </button>
                                        </div>
                                        <input
                                            value={pickerQuery}
                                            onChange={(e) => setPickerQuery(e.target.value)}
                                            placeholder="Search by number or title"
                                            className="mb-2 w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm"
                                        />
                                        <ul className="max-h-40 overflow-y-auto">
                                            {pickerResults.length === 0 && <li className="px-2 py-1.5 text-xs text-slate-500">Nothing found.</li>}
                                            {pickerResults.map((hit) => (
                                                <li key={`${hit.type}:${hit.id}`}>
                                                    <button
                                                        type="button"
                                                        onClick={() => addLink(hit)}
                                                        className="flex w-full items-center justify-between gap-3 rounded px-2 py-1.5 text-left hover:bg-slate-50"
                                                    >
                                                        <span className="truncate">
                                                            {hit.number ? `${hit.number} · ` : ''}
                                                            {hit.title}
                                                        </span>
                                                        {hit.status && <span className="shrink-0 text-xs text-slate-500">{hit.status}</span>}
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                                {error && <p className="mb-2 text-xs text-red-600">{error}</p>}
                                <div className="flex gap-2">
                                    <textarea
                                        value={body}
                                        onChange={onBodyChange}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter' && !e.shiftKey) {
                                                e.preventDefault();
                                                send(e);
                                            }
                                        }}
                                        rows={2}
                                        maxLength={5000}
                                        placeholder="Write a message (Enter to send, Shift+Enter for a new line)"
                                        className="flex-1 resize-none rounded-md border border-slate-300 px-3 py-2 text-sm"
                                    />
                                    <div className="flex flex-col justify-end gap-1.5">
                                        <button
                                            type="button"
                                            onClick={() => setPickerOpen((open) => !open)}
                                            disabled={linked.length >= MAX_LINKS}
                                            title={linked.length >= MAX_LINKS ? `Up to ${MAX_LINKS} links per message` : 'Link a project, task or ticket'}
                                            className="rounded-md border border-slate-300 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                                        >
                                            Link record
                                        </button>
                                        <input ref={fileInputRef} type="file" multiple accept={FILE_ACCEPT} onChange={addFiles} className="hidden" />
                                        <button
                                            type="button"
                                            onClick={() => fileInputRef.current?.click()}
                                            disabled={files.length >= MAX_FILES}
                                            aria-label="Attach files"
                                            title={files.length >= MAX_FILES ? `Up to ${MAX_FILES} files per message` : 'Attach files'}
                                            className="rounded-md border border-slate-300 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                                        >
                                            📎 Attach
                                        </button>
                                        <button
                                            type="submit"
                                            disabled={sending || (body.trim() === '' && files.length === 0)}
                                            className="rounded-md bg-brand-teal px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                                        >
                                            Send
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </>
                    )}
                </section>
            </div>
            {groupOpen && (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
        <form onSubmit={createGroup} className="w-full max-w-md space-y-3 rounded-lg bg-white p-5 shadow-lg">
            <h2 className="text-base font-semibold">New group</h2>
            <input
                value={groupName}
                onChange={(e) => setGroupName(e.target.value)}
                maxLength={120}
                placeholder="Group name"
                className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
            />
            <div className="relative">
                <input
                    value={groupQuery}
                    onChange={(e) => setGroupQuery(e.target.value)}
                    placeholder="Add people (type at least 2 letters)"
                    className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                />
                {groupResults.length > 0 && (
                    <ul className="absolute left-0 right-0 top-full z-10 mt-1 max-h-48 overflow-y-auto rounded-md border border-slate-200 bg-white shadow">
                        {groupResults.map((person) => (
                            <li key={person.id}>
                                <button
                                    type="button"
                                    onClick={() => pickGroupMember(person)}
                                    className="w-full px-3 py-2 text-left text-sm hover:bg-slate-50"
                                >
                                    {person.name}
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {groupPicked.length > 0 && (
                <div className="flex flex-wrap gap-1.5">
                    {groupPicked.map((person) => (
                        <span
                            key={person.id}
                            className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-700"
                        >
                            {person.name}
                            <button
                                type="button"
                                onClick={() => setGroupPicked((current) => current.filter((p) => p.id !== person.id))}
                                aria-label={`Remove ${person.name}`}
                                className="text-slate-500 hover:text-slate-900"
                            >
                                ×
                            </button>
                        </span>
                    ))}
                </div>
            )}
            {groupError && <p className="text-xs text-red-600">{groupError}</p>}
            <div className="flex justify-end gap-2">
                <button type="button" onClick={closeGroupForm} className="rounded-md border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">
                    Cancel
                </button>
                <button
                    type="submit"
                    disabled={groupSaving || groupName.trim().length < 2 || groupPicked.length === 0}
                    className="rounded-md bg-brand-teal px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    Create group
                </button>
            </div>
        </form>
    </div>
)}
            {channelOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                    <form onSubmit={createChannel} className="w-full max-w-md space-y-3 rounded-lg bg-white p-5 shadow-lg">
                        <h2 className="text-base font-semibold">New channel</h2>
                        <p className="text-xs text-slate-500">
                            Choose a project or unit you belong to that does not already have an active channel.
                        </p>
                        {channelOptionsLoading ? (
                            <p className="text-sm text-slate-500">Loading projects and units…</p>
                        ) : channelOptions.projects.length === 0 && channelOptions.units.length === 0 ? (
                            <p className="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600">
                                Nothing to create. Every project and unit you can access already has an active channel (or you are not on any yet). Archive one first if you need to recreate it.
                            </p>
                        ) : (
                            <>
                                <input
                                    value={channelName}
                                    onChange={(e) => setChannelName(e.target.value)}
                                    maxLength={120}
                                    placeholder="Channel name (optional — defaults to project/unit name)"
                                    className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                                />
                                <label className="block text-xs text-slate-600">
                                    Project
                                    <select
                                        value={channelProjectId}
                                        onChange={(e) => {
                                            setChannelProjectId(e.target.value);
                                            if (e.target.value !== '') {
                                                setChannelUnitId('');
                                            }
                                        }}
                                        className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900"
                                    >
                                        <option value="">— None —</option>
                                        {channelOptions.projects.map((project) => (
                                            <option key={project.id} value={String(project.id)}>
                                                {project.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="block text-xs text-slate-600">
                                    Unit
                                    <select
                                        value={channelUnitId}
                                        onChange={(e) => {
                                            setChannelUnitId(e.target.value);
                                            if (e.target.value !== '') {
                                                setChannelProjectId('');
                                            }
                                        }}
                                        className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900"
                                    >
                                        <option value="">— None —</option>
                                        {channelOptions.units.map((unit) => (
                                            <option key={unit.id} value={String(unit.id)}>
                                                {unit.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </>
                        )}
                        {channelError && <p className="text-xs text-red-600">{channelError}</p>}
                        <div className="flex justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => {
                                    setChannelOpen(false);
                                    setChannelError(null);
                                    setChannelProjectId('');
                                    setChannelUnitId('');
                                    setChannelName('');
                                }}
                                className="rounded-md border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={
                                    channelSaving ||
                                    channelOptionsLoading ||
                                    (channelProjectId === '' && channelUnitId === '')
                                }
                                className="rounded-md bg-brand-teal px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                            >
                                Create channel
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </>
    );
}

ChatIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
