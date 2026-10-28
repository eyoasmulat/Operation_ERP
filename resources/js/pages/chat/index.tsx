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
    members: GroupMember[];
};

type ApiResult<T> = {
    ok: boolean;
    status: number;
    data: T | null;
    errors?: Record<string, string[]>;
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
    const { auth } = usePage<{ auth: { user: { id: number } } }>().props;
    const me = auth.user.id;

    const [conversations, setConversations] = useState<Conversation[]>([]);
    const [activeId, setActiveId] = useState<number | null>(null);
    const [messages, setMessages] = useState<Message[]>([]);
    const [body, setBody] = useState('');
    const [replyTo, setReplyTo] = useState<Message | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [query, setQuery] = useState('');
    const [people, setPeople] = useState<Person[]>([]);
    const [searchTerm, setSearchTerm] = useState('');
    const [searchHits, setSearchHits] = useState<SearchHit[]>([]);
    const [searchDone, setSearchDone] = useState(false);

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
        const result = await api<Conversation[]>(sync ? '/chat/conversations?sync=1' : '/chat/conversations');

        if (result.ok && Array.isArray(result.data)) {
            setConversations(result.data);
        }
    }, []);

    const markRead = useCallback(async (id: number) => {
        await api(`/chat/${id}/read`, 'POST');
    }, []);

    const openConversation = useCallback(
        async (id: number) => {
            activeRef.current = id;
            lastIdRef.current = 0;
            setActiveId(id);
            setMessages([]);
            setReplyTo(null);
            setLinked([]);
            setFiles([]);
            setPickerOpen(false);
            setError(null);

            const result = await api<Message[]>(`/chat/${id}/messages`);

            if (activeRef.current !== id) {
                return;
            }

            if (!result.ok || !Array.isArray(result.data)) {
                setError('You cannot open this conversation.');
                return;
            }

            setMessages(result.data);
            lastIdRef.current = result.data.length ? result.data[result.data.length - 1].id : 0;

            await markRead(id);
            await loadConversations();
        },
        [loadConversations, markRead],
    );

    // Fetch what is new in the open conversation and refresh the list (unread badges).
    const pollNowRef = useRef<() => Promise<void>>(async () => {});
    const tickRef = useRef(0);
    const inFlightRef = useRef(false);

    pollNowRef.current = async () => {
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

            loadConversations(tickRef.current % 15 === 0);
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
        loadConversations(true);

        const timer = window.setInterval(() => {
            void pollNowRef.current();
        }, realtime ? 20000 : 4000);

        return () => window.clearInterval(timer);
    }, [loadConversations, realtime]);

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

    // Search the text and file names of messages in the conversations this person can open.
useEffect(() => {
    const term = searchTerm.trim();

    if (term.length < 2) {
        setSearchHits([]);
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
        setSearchDone(true);
    }, 300);

    return () => {
        cancelled = true;
        window.clearTimeout(timer);
    };
}, [searchTerm]);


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

    setDetails(result.ok && result.data ? (result.data as GroupDetails) : null);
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
        setMessages([]);
    } else {
        await loadDetails(activeId);
    }

    await loadConversations();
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
        setQuery('');
        setPeople([]);

        const result = await api<{ id: number }>(`/chat/direct/${person.id}`, 'POST');
        const id = (result.data as unknown as { id?: number } | null)?.id;

        if (!result.ok || !id) {
            setError('You cannot start a chat with that person.');
            return;
        }

        await loadConversations();
        await openConversation(id);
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

    const active = conversations.find((c) => c.id === activeId) ?? null;
    const byId = new Map(messages.map((m) => [m.id, m]));

    return (
        <>
            <Head title="Chat" />
            <PageHeader title="Chat" description="Direct messages, groups, and the channels of your projects and units." />

            <div className="grid h-[calc(100vh-14rem)] min-h-[28rem] grid-cols-1 overflow-hidden rounded-lg border border-slate-200 bg-white md:grid-cols-[18rem_1fr]">
                <aside className="flex min-h-0 flex-col border-b border-slate-200 md:border-b-0 md:border-r">
                    <div className="relative border-b border-slate-200 p-3">
                        <input
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder="Find a person to message"
                            className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                        />
                        {people.length > 0 && (
                            <ul className="absolute left-3 right-3 top-full z-10 mt-1 overflow-hidden rounded-md border border-slate-200 bg-white shadow">
                                {people.map((person) => (
                                    <li key={person.id}>
                                        <button
                                            type="button"
                                            onClick={() => startChat(person)}
                                            className="w-full px-3 py-2 text-left text-sm hover:bg-slate-50"
                                        >
                                            {person.name}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

<div className="border-b border-slate-200 p-3">
    <button
        type="button"
        onClick={() => setGroupOpen(true)}
        className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50"
    >
        + New group
    </button>
</div>
                   <div className="border-b border-slate-200 p-3">
    <input
        value={searchTerm}
        onChange={(e) => setSearchTerm(e.target.value)}
        placeholder="Search messages and files"
        className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
    />
</div>

{searchTerm.trim().length >= 2 ? (
    <ul className="min-h-0 flex-1 divide-y divide-slate-100 overflow-y-auto">
        {searchDone && searchHits.length === 0 && <li className="p-4 text-sm text-slate-500">No messages found.</li>}
        {searchHits.map((hit) => (
            <li key={hit.message_id}>
                <button
                    type="button"
                    onClick={() => {
                        openConversation(hit.conversation_id);
                        setSearchTerm('');
                    }}
                    className="block w-full px-4 py-3 text-left text-sm hover:bg-slate-50"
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
                                    <span className="truncate">{c.type === 'channel' ? '# ' : c.type === 'group' ? '👥 ' : ''}{c.title}</span>
                                    {c.unread > 0 && (
                                        <span className="shrink-0 rounded-full bg-brand-teal px-2 py-0.5 text-xs font-medium text-white">
                                            {c.unread}
                                        </span>
                                    )}
                                </button>
                            </li>
                        ))}
                     </ul>
                    )}
                </aside>

                <section className="flex min-h-0 flex-col">
                    {active === null ? (
                        <div className="flex flex-1 items-center justify-center p-6 text-sm text-slate-500">
                            {error ?? 'Select a conversation or start a new one.'}
                        </div>
                    ) : (
                        <>
                            <header className="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 text-sm font-medium">
    <span className="truncate">
        {active.type === 'channel' ? '# ' : active.type === 'group' ? '👥 ' : ''}
        {active.title}
    </span>
    {active.type === 'group' && (
        <button type="button" onClick={toggleMembers} className="shrink-0 text-xs font-normal underline">
            {membersOpen ? 'Hide members' : 'Members'}
        </button>
    )}
</header>

{membersOpen && details && (
    <div className="border-b border-slate-200 bg-slate-50 px-4 py-3 text-sm">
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

                            <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-4 py-3">
                                {messages.map((m) => {
                                    const mine = m.user_id === me;
                                    const parent = m.parent_message_id ? byId.get(m.parent_message_id) : null;
                                    const mentionsMe = (m.mentioned_user_ids ?? []).includes(me);

                                    return (
                                        <div key={m.id} className={`flex ${mine ? 'justify-end' : 'justify-start'}`}>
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
                                                <div className="mt-1 flex items-center justify-between gap-3 text-[11px] opacity-70">
                                                    <span>{formatTime(m.created_at)}</span>
                                                    <button type="button" onClick={() => setReplyTo(m)} className="underline">
                                                        Reply
                                                    </button>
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
        </>
    );
}

ChatIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
