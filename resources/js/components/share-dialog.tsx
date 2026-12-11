import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type DocumentShareItem } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { LoaderCircle, Share2, X } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface ShareDialogProps {
    documentId: number;
    ownerName: string;
    shares: DocumentShareItem[];
}

const selectClass =
    'border-input bg-background focus-visible:ring-ring h-9 rounded-md border px-2 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none';

export function ShareDialog({ documentId, ownerName, shares }: ShareDialogProps) {
    const form = useForm({ email: '', role: 'editor' as 'editor' | 'viewer' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('documents.shares.store', documentId), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => form.reset('email'),
        });
    };

    const changeRole = (share: DocumentShareItem, role: string) => {
        router.post(route('documents.shares.store', documentId), { email: share.user.email, role }, { preserveScroll: true, preserveState: true });
    };

    const revoke = (share: DocumentShareItem) => {
        router.delete(route('documents.shares.destroy', [documentId, share.id]), { preserveScroll: true, preserveState: true });
    };

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button size="sm">
                    <Share2 className="size-4" /> Share
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Share document</DialogTitle>
                    <DialogDescription>People you add can open it from their “Shared with me” list. Editors can change content; viewers can only read.</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="flex flex-col gap-2">
                    <Label htmlFor="share-email">Add people by email</Label>
                    <div className="flex gap-2">
                        <Input
                            id="share-email"
                            type="email"
                            required
                            placeholder="bob@ajaia.test"
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                            className="flex-1"
                        />
                        <select aria-label="Role" className={selectClass} value={form.data.role} onChange={(e) => form.setData('role', e.target.value as 'editor' | 'viewer')}>
                            <option value="editor">Can edit</option>
                            <option value="viewer">Can view</option>
                        </select>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            Share
                        </Button>
                    </div>
                    <InputError message={form.errors.email || form.errors.role} />
                </form>

                <div className="mt-2">
                    <p className="mb-2 text-sm font-medium">People with access</p>
                    <ul className="divide-y rounded-md border text-sm">
                        <li className="flex items-center justify-between px-3 py-2">
                            <span>
                                {ownerName} <span className="text-muted-foreground">(you)</span>
                            </span>
                            <span className="text-muted-foreground">Owner</span>
                        </li>
                        {shares.map((share) => (
                            <li key={share.id} className="flex items-center justify-between gap-2 px-3 py-2">
                                <div className="min-w-0">
                                    <p className="truncate">{share.user.name}</p>
                                    <p className="text-muted-foreground truncate text-xs">{share.user.email}</p>
                                </div>
                                <div className="flex items-center gap-1">
                                    <select aria-label={`Role for ${share.user.name}`} className={selectClass} value={share.role} onChange={(e) => changeRole(share, e.target.value)}>
                                        <option value="editor">Can edit</option>
                                        <option value="viewer">Can view</option>
                                    </select>
                                    <Button variant="ghost" size="icon" aria-label={`Remove ${share.user.name}`} onClick={() => revoke(share)}>
                                        <X className="size-4" />
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                    {shares.length === 0 && <p className="text-muted-foreground mt-2 text-xs">Only you can see this document.</p>}
                </div>
            </DialogContent>
        </Dialog>
    );
}
