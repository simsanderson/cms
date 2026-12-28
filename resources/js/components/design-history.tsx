import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Confirm, Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

export type Version = { id: number; when: string; who: string | null };

/** What was published before, newest first: each can be looked at on the site, or brought back. */
export function DesignHistory({ open, versions, to, onClose }: { open: boolean; versions: Version[]; to: string | null; onClose: () => void }) {
    const [restoring, setRestoring] = useState<number | null>(null);

    return (
        <>
            <Modal open={open} onClose={onClose} title={__('History')} description={__('How it was each time it was published, newest first.')}>
                <ul className="grid gap-1">
                    {versions.map((one, i) => (
                        <li key={one.id} className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="me-auto">{one.when}{one.who ? ` · ${one.who}` : ''}{i === 0 ? ` · ${__('Current')}` : ''}</span>
                            {to !== null && <Button asChild size="sm" variant="ghost"><a href={`/admin/design/preview?version=${one.id}&to=${encodeURIComponent(to)}`} target="_blank" rel="noopener">{__('View')}</a></Button>}
                            {i > 0 && <Button type="button" size="sm" variant="outline" onClick={() => setRestoring(one.id)}>{__('Bring back')}</Button>}
                        </li>
                    ))}
                </ul>
            </Modal>
            <Confirm open={restoring !== null} title={__('Bring back')} question={__('The public site goes back to how it was then, at once. What is there now stays in the history.')}
                onClose={() => setRestoring(null)} onYes={() => router.post(`/admin/design/history/${restoring}`, {}, { preserveState: false, preserveScroll: true })} />
        </>
    );
}
