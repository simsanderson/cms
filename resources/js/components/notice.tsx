import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast, Toaster } from 'sonner';
import { Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';
import type { Shared } from '@/types';

function CopyText({ text }: { text: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <div className="mb-3 flex gap-2">
            <input readOnly value={text} onFocus={(e) => e.target.select()} aria-label={__('Link')}
                className="border-input bg-background text-foreground min-w-0 flex-1 rounded-md border px-3 py-1.5 text-sm" />
            <Button variant="outline" onClick={() => navigator.clipboard.writeText(text).then(() => setCopied(true))}>
                {copied ? __('Copied') : __('Copy')}
            </Button>
        </div>
    );
}

/** What the server has to say after an action. */
export function Notices() {
    const { notice } = usePage<Shared>().props;
    const [sticky, setSticky] = useState<Shared['notice']>(null);

    useEffect(() => {
        if (!notice) return;
        if (notice.sticky) setSticky(notice);
        else toast[notice.type](notice.title, { description: notice.body ?? undefined, id: notice.id });
    }, [notice?.id]);

    return (
        <>
            <Toaster position="bottom-center" richColors theme={document.documentElement.classList.contains('dark') ? 'dark' : 'light'} containerAriaLabel={__('Notifications')} />
            {sticky && (
                <Modal open onClose={() => setSticky(null)} title={sticky.title} description={sticky.body}>
                    {sticky.copy && <CopyText key={sticky.id} text={sticky.copy} />}
                    <div className="flex justify-end"><Button onClick={() => setSticky(null)}>{__('OK')}</Button></div>
                </Modal>
            )}
        </>
    );
}
