import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CheckCircle2, X } from 'lucide-react';
import { useEffect, useState } from 'react';

/** Shows the session "success" flash as a small auto-dismissing toast. */
export function FlashMessage() {
    const { flash } = usePage<SharedData>().props;
    const [message, setMessage] = useState<string | null>(null);

    useEffect(() => {
        if (!flash?.success) return;
        setMessage(flash.success);
        const t = setTimeout(() => setMessage(null), 4000);
        return () => clearTimeout(t);
    }, [flash?.success]);

    if (!message) return null;

    return (
        <div
            role="status"
            className="bg-foreground text-background fixed right-4 bottom-4 z-50 flex items-center gap-2 rounded-lg px-4 py-2.5 text-sm shadow-lg"
        >
            <CheckCircle2 className="size-4 text-emerald-400" />
            {message}
            <button type="button" aria-label="Dismiss" onClick={() => setMessage(null)} className="ml-1 opacity-70 hover:opacity-100">
                <X className="size-4" />
            </button>
        </div>
    );
}
