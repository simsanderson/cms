import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Confirm } from '@/components/modal';
import { __ } from '@/lib/words';

// A screen may hold several forms, each with a guard: one question answers for all of them.
let answered = false;

/** Closing the tab or reloading is the browser's to ask about: a page cannot draw its own pop-up there. */
export function useUnsavedWarning(dirty: boolean) {
    useEffect(() => {
        if (!dirty) return;

        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);
}

/** Leaving a screen with changes not saved asks first, in our own pop-up. */
export function LeaveGuard({ dirty }: { dirty: boolean }) {
    const [leaving, setLeaving] = useState<(() => void) | null>(null);
    const unsaved = useRef(dirty);
    unsaved.current = dirty;
    useUnsavedWarning(dirty);

    useEffect(() => router.on('before', (event) => {
        const { url, method, data, prefetch, only } = event.detail.visit;

        // Saving, and fetching part of this same screen again, lose nothing.
        if (!unsaved.current || answered || event.defaultPrevented || method !== 'get' || prefetch || only.length > 0) return;

        event.preventDefault();
        setLeaving(() => () => { answered = true; router.visit(url, { data }); answered = false; });
    }), []);

    return <Confirm open={leaving !== null} danger title={__('Leave without saving')} question={__('What you changed here is not saved and will be lost.')}
        onClose={() => setLeaving(null)} onYes={() => { window.dispatchEvent(new Event('unsaved:forget')); leaving?.(); }} />;
}
