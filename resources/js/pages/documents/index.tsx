import { FlashMessage } from '@/components/flash-message';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { timeAgo } from '@/lib/time';
import { type BreadcrumbItem, type OwnedDocumentSummary, type SharedDocumentSummary } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileText, LoaderCircle, Plus, Trash2, Upload, Users } from 'lucide-react';
import { useRef, useState, type ChangeEvent, type ReactNode } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Documents', href: '/documents' }];

const ACCEPT = '.txt,.md,.markdown,.docx';
const MAX_BYTES = 2 * 1024 * 1024;

interface Props {
    owned: OwnedDocumentSummary[];
    shared: SharedDocumentSummary[];
}

export default function DocumentsIndex({ owned, shared }: Props) {
    const [creating, setCreating] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);
    const importForm = useForm<{ file: File | null }>({ file: null });

    const createDocument = () => {
        router.post(route('documents.store'), {}, { onStart: () => setCreating(true), onFinish: () => setCreating(false) });
    };

    const onFileChosen = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = ''; // allow re-selecting the same file
        if (!file) return;

        // Fast client-side checks; the server validates again.
        importForm.clearErrors();
        const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
        if (!['txt', 'md', 'markdown', 'docx'].includes(ext)) {
            importForm.setError('file', 'Only .txt, .md and .docx files can be imported.');
            return;
        }
        if (file.size > MAX_BYTES) {
            importForm.setError('file', 'Files must be 2 MB or smaller.');
            return;
        }

        importForm.transform(() => ({ file }));
        importForm.post(route('documents.import'), { forceFormData: true });
    };

    const deleteDocument = (doc: OwnedDocumentSummary) => {
        const warning = doc.shares_count > 0 ? ` It is shared with ${doc.shares_count} ${doc.shares_count === 1 ? 'person' : 'people'} who will lose access.` : '';
        if (!confirm(`Delete "${doc.title}"? This cannot be undone.${warning}`)) return;
        router.delete(route('documents.destroy', doc.id), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Documents" />
            <FlashMessage />

            <div className="mx-auto flex w-full max-w-5xl flex-col gap-8 p-4 sm:p-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Documents</h1>
                        <p className="text-muted-foreground text-sm">Create, import and share documents with your team.</p>
                    </div>
                    <div className="flex flex-col items-stretch gap-1 sm:items-end">
                        <div className="flex gap-2">
                            <Button variant="outline" onClick={() => fileInput.current?.click()} disabled={importForm.processing}>
                                {importForm.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Upload className="size-4" />}
                                Import file
                            </Button>
                            <Button onClick={createDocument} disabled={creating}>
                                {creating ? <LoaderCircle className="size-4 animate-spin" /> : <Plus className="size-4" />}
                                New document
                            </Button>
                        </div>
                        <p className="text-muted-foreground text-xs">Import supports .txt, .md and .docx (max 2 MB).</p>
                        <InputError message={importForm.errors.file} />
                        <input ref={fileInput} type="file" accept={ACCEPT} className="hidden" onChange={onFileChosen} data-testid="import-input" />
                    </div>
                </header>

                <Section title="My documents" count={owned.length}>
                    {owned.length === 0 ? (
                        <Empty>You haven't created any documents yet. Start a new one or import a file.</Empty>
                    ) : (
                        owned.map((doc) => (
                            <Row
                                key={doc.id}
                                href={route('documents.show', doc.id)}
                                title={doc.title}
                                meta={`Edited ${timeAgo(doc.updated_at)}`}
                                badge={
                                    doc.shares_count > 0 ? (
                                        <Badge variant="secondary" className="gap-1">
                                            <Users className="size-3" /> Shared with {doc.shares_count}
                                        </Badge>
                                    ) : (
                                        <Badge variant="outline">Private</Badge>
                                    )
                                }
                                action={
                                    <Button variant="ghost" size="icon" aria-label={`Delete ${doc.title}`} onClick={() => deleteDocument(doc)}>
                                        <Trash2 className="size-4" />
                                    </Button>
                                }
                            />
                        ))
                    )}
                </Section>

                <Section title="Shared with me" count={shared.length}>
                    {shared.length === 0 ? (
                        <Empty>Nothing has been shared with you yet.</Empty>
                    ) : (
                        shared.map((doc) => (
                            <Row
                                key={doc.id}
                                href={route('documents.show', doc.id)}
                                title={doc.title}
                                meta={`Owned by ${doc.owner.name} · Edited ${timeAgo(doc.updated_at)}`}
                                badge={<Badge variant={doc.role === 'editor' ? 'default' : 'secondary'}>{doc.role === 'editor' ? 'Can edit' : 'View only'}</Badge>}
                            />
                        ))
                    )}
                </Section>
            </div>
        </AppLayout>
    );
}

function Section({ title, count, children }: { title: string; count: number; children: ReactNode }) {
    return (
        <section aria-label={title}>
            <h2 className="text-muted-foreground mb-2 text-sm font-medium tracking-wide uppercase">
                {title} <span className="text-muted-foreground/70">({count})</span>
            </h2>
            <ul className="divide-y rounded-xl border">{children}</ul>
        </section>
    );
}

function Row({ href, title, meta, badge, action }: { href: string; title: string; meta: string; badge?: ReactNode; action?: ReactNode }) {
    return (
        <li className="hover:bg-accent/50 flex items-center gap-3 px-4 py-3 transition-colors">
            <FileText className="text-muted-foreground size-5 shrink-0" />
            <Link href={href} className="min-w-0 flex-1">
                <p className="truncate font-medium">{title}</p>
                <p className="text-muted-foreground truncate text-xs">{meta}</p>
            </Link>
            {badge}
            {action}
        </li>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return <li className="text-muted-foreground px-4 py-8 text-center text-sm">{children}</li>;
}
