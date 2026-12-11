import { RichTextEditor } from '@/components/editor/rich-text-editor';
import { FlashMessage } from '@/components/flash-message';
import { ShareDialog } from '@/components/share-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { HttpError, patchJson } from '@/lib/http';
import { timeAgo } from '@/lib/time';
import { type BreadcrumbItem, type DocumentAccess, type DocumentPayload, type DocumentShareItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { AlertTriangle, Check, CloudOff, Eye, LoaderCircle } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

interface Props {
    document: DocumentPayload;
    access: DocumentAccess;
    shares: DocumentShareItem[];
}

type SaveStatus = 'saved' | 'pending' | 'saving' | 'error' | 'conflict';

interface SaveResponse {
    version: number;
    title: string;
    updated_at: string;
}

const AUTOSAVE_DELAY_MS = 800;

export default function EditDocument({ document: doc, access, shares }: Props) {
    const [title, setTitle] = useState(doc.title);
    const [status, setStatus] = useState<SaveStatus>('saved');
    const [error, setError] = useState<string | null>(null);
    const [lastSavedAt, setLastSavedAt] = useState(doc.updated_at);

    // Mutable save machinery lives in refs so the editor doesn't re-render per keystroke.
    const version = useRef(doc.version);
    const pending = useRef<{ title?: string; content?: string }>({});
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const inFlight = useRef(false);
    const halted = useRef(false); // set on conflict / lost access

    const flush = useCallback(async () => {
        clearTimeout(timer.current);
        if (inFlight.current || halted.current) return;
        const payload = pending.current;
        if (payload.title === undefined && payload.content === undefined) return;

        pending.current = {};
        inFlight.current = true;
        setStatus('saving');

        try {
            const res = await patchJson<SaveResponse>(route('documents.update', doc.id), { ...payload, version: version.current });
            version.current = res.version;
            setLastSavedAt(res.updated_at);
            setError(null);
            setStatus(Object.keys(pending.current).length ? 'pending' : 'saved');
        } catch (e) {
            const err = e as HttpError;
            // Put unsent changes back so nothing typed is lost (newer edits win).
            pending.current = { ...payload, ...pending.current };
            setError(err.message);
            if (err.status === 409 || err.status === 403) {
                halted.current = true;
                setStatus('conflict');
            } else {
                setStatus('error');
                // Retry transient failures (offline, 5xx); validation errors wait for the next edit.
                if (err.status === 0 || err.status >= 500) timer.current = setTimeout(flush, 3000);
            }
        } finally {
            inFlight.current = false;
        }

        if (!halted.current && Object.keys(pending.current).length) {
            timer.current = setTimeout(flush, AUTOSAVE_DELAY_MS);
        }
    }, [doc.id]);

    const queue = useCallback(
        (change: { title?: string; content?: string }) => {
            if (halted.current) return;
            pending.current = { ...pending.current, ...change };
            setStatus('pending');
            clearTimeout(timer.current);
            timer.current = setTimeout(flush, AUTOSAVE_DELAY_MS);
        },
        [flush],
    );

    const onTitleChange = (value: string) => {
        setTitle(value);
        if (value.trim() === '') {
            setError('Title cannot be empty.');
            setStatus('error');
            return;
        }
        if (value.length > 255) {
            setError('Title must be 255 characters or fewer.');
            setStatus('error');
            return;
        }
        setError(null);
        queue({ title: value });
    };

    // Ctrl/Cmd+S saves immediately; warn before leaving with unsaved changes.
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                flush();
            }
        };
        const onBeforeUnload = (e: BeforeUnloadEvent) => {
            if (inFlight.current || Object.keys(pending.current).length) e.preventDefault();
        };
        window.addEventListener('keydown', onKey);
        window.addEventListener('beforeunload', onBeforeUnload);
        return () => {
            window.removeEventListener('keydown', onKey);
            window.removeEventListener('beforeunload', onBeforeUnload);
            clearTimeout(timer.current);
        };
    }, [flush]);

    // Flush when navigating away inside the app.
    useEffect(() => router.on('before', () => void flush()), [flush]);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Documents', href: '/documents' },
        { title: title || 'Untitled', href: route('documents.show', doc.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title || 'Untitled'} />
            <FlashMessage />

            <div className="flex flex-1 flex-col">
                <div className="flex flex-wrap items-center gap-3 border-b px-4 py-3 sm:px-6">
                    <input
                        aria-label="Document title"
                        value={title}
                        maxLength={255}
                        readOnly={!access.can_edit}
                        onChange={(e) => onTitleChange(e.target.value)}
                        onBlur={() => flush()}
                        onKeyDown={(e) => e.key === 'Enter' && (e.currentTarget.blur(), flush())}
                        className="hover:border-input focus:border-ring min-w-0 flex-1 rounded-md border border-transparent bg-transparent px-2 py-1 text-xl font-semibold outline-none read-only:hover:border-transparent"
                    />
                    <RoleBadge role={access.role} ownerName={doc.owner.name} />
                    {access.can_edit && <SaveIndicator status={status} lastSavedAt={lastSavedAt} />}
                    {access.can_share && <ShareDialog documentId={doc.id} ownerName={doc.owner.name} shares={shares} />}
                </div>

                {!access.can_edit && (
                    <Banner icon={<Eye className="size-4" />}>
                        You have view-only access. Ask {doc.owner.name} for edit access.
                    </Banner>
                )}
                {status === 'conflict' && (
                    <Banner tone="danger" icon={<AlertTriangle className="size-4" />}>
                        {error}{' '}
                        <Button size="sm" variant="outline" className="ml-2" onClick={() => router.reload()}>
                            Reload
                        </Button>
                    </Banner>
                )}
                {status === 'error' && error && (
                    <Banner tone="danger" icon={<CloudOff className="size-4" />}>
                        {error}
                    </Banner>
                )}

                <RichTextEditor content={doc.content} editable={access.can_edit && status !== 'conflict'} onChange={(html) => queue({ content: html })} />
            </div>
        </AppLayout>
    );
}

function RoleBadge({ role, ownerName }: { role: DocumentAccess['role']; ownerName: string }) {
    if (role === 'owner') return <Badge variant="outline">Owner</Badge>;
    return (
        <Badge variant="secondary" title={`Shared by ${ownerName}`}>
            {role === 'editor' ? 'Shared · can edit' : 'Shared · view only'}
        </Badge>
    );
}

function SaveIndicator({ status, lastSavedAt }: { status: SaveStatus; lastSavedAt: string }) {
    const content = {
        saved: (
            <>
                <Check className="size-3.5" /> Saved {timeAgo(lastSavedAt)}
            </>
        ),
        pending: <>Unsaved changes…</>,
        saving: (
            <>
                <LoaderCircle className="size-3.5 animate-spin" /> Saving…
            </>
        ),
        error: (
            <>
                <CloudOff className="size-3.5" /> Not saved
            </>
        ),
        conflict: (
            <>
                <AlertTriangle className="size-3.5" /> Out of date
            </>
        ),
    }[status];

    return (
        <span aria-live="polite" className="text-muted-foreground flex items-center gap-1 text-xs whitespace-nowrap">
            {content}
        </span>
    );
}

function Banner({ children, icon, tone = 'info' }: { children: React.ReactNode; icon: React.ReactNode; tone?: 'info' | 'danger' }) {
    return (
        <div
            role={tone === 'danger' ? 'alert' : 'status'}
            className={
                tone === 'danger'
                    ? 'flex items-center gap-2 border-b border-red-200 bg-red-50 px-6 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200'
                    : 'bg-muted text-muted-foreground flex items-center gap-2 border-b px-6 py-2 text-sm'
            }
        >
            {icon}
            {children}
        </div>
    );
}
