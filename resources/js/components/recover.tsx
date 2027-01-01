import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';
import type { Shared } from '@/types';

// `extra` is what the screen shows beside the data, such as the chosen picture's preview.
type Kept<T, E> = { at: number; data: T; extra?: E; base: string };
type Props<T, E> = { data: T; extra?: E; dirty: boolean; restore: (data: T, extra?: E) => void };

/** A file waiting to be uploaded cannot be kept; it is chosen again. */
const words = (value: unknown) => JSON.stringify(value, (_, one) => (one instanceof Blob ? null : one));

/**
 * Changes not saved yet are kept on this device, so a closed tab, a flat battery or a signed-out
 * session does not lose them. They are offered back on the same screen, and forgotten once saved.
 */
export function Recover<T, E = undefined>(props: Props<T, E>) {
    const page = usePage<Shared>();
    const key = `unsaved:${page.props.user?.id ?? 0}:${page.url.split('?')[0]}`;
    const current = useRef(key);
    current.current = key;

    // A save that worked, including one that moves on to another screen: what was kept for the
    // screen it was sent from is no longer needed.
    useEffect(() => {
        let from: string | null = null;
        const start = router.on('start', (event) => { from = event.detail.visit.method === 'get' ? null : current.current; });
        const success = router.on('success', (event) => {
            if (from && Object.keys(event.detail.page.props.errors ?? {}).length === 0) localStorage.removeItem(from);
            from = null;
        });

        return () => { start(); success(); };
    }, []);

    // A new record moves to its own address once saved, and starts afresh there.
    return <Offer key={key} at={key} {...props} />;
}

function Offer<T, E>({ at: key, data, extra, dirty, restore }: Props<T, E> & { at: string }) {
    // What the screen opened with, to tell whether it has changed elsewhere since.
    const [base] = useState(() => words(data));
    const [found, setFound] = useState<Kept<T, E> | null>(() => {
        try {
            const kept = JSON.parse(localStorage.getItem(key) ?? 'null') as Kept<T, E> | null;

            return kept && words(kept.data) !== words(data) ? kept : null;
        } catch {
            return null;
        }
    });
    const changed = useRef(false);

    const forget = () => localStorage.removeItem(key);

    useEffect(() => {
        if (!dirty) {
            // Only what was changed here is forgotten: one still being offered stays.
            if (changed.current) forget();
            changed.current = false;

            return;
        }

        changed.current = true;
        const write = () => {
            try {
                localStorage.setItem(key, words({ at: Date.now(), data, extra, base }));
            } catch {
                // No room on this device; saving still works as ever.
            }
        };
        const timer = setTimeout(write, 800);
        window.addEventListener('pagehide', write);

        return () => { clearTimeout(timer); window.removeEventListener('pagehide', write); };
    }, [data, dirty]);

    // Said when someone chooses to leave without saving.
    useEffect(() => {
        window.addEventListener('unsaved:forget', forget);

        return () => window.removeEventListener('unsaved:forget', forget);
    }, []);

    if (!found) return null;

    const when = new Date(found.at).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' });

    return (
        <div role="status" className="flex flex-wrap items-center gap-2 rounded-md border border-amber-500 p-3 text-sm">
            <p className="me-auto">
                {__('Changes you made on :when were not saved.', { when })}
                {found.base !== base && ` ${__('This has been changed since then.')}`}
            </p>
            <Button type="button" size="sm" onClick={() => { restore(found.data, found.extra); setFound(null); }}>{__('Bring them back')}</Button>
            <Button type="button" size="sm" variant="ghost" onClick={() => { forget(); setFound(null); }}>{__('Throw them away')}</Button>
        </div>
    );
}
