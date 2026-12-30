import { usePage } from '@inertiajs/react';
import { Sparkles, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

/** The companion, a press away on every screen. The window stays as it was while closed. */
export function CompanionButton() {
    const { companion } = usePage<{ companion: boolean }>().props;
    const path = usePage().url.split('?')[0];
    const [open, setOpen] = useState(false);
    const [from, setFrom] = useState<string | null>(null);

    if (!companion || path === '/admin/companion') return null;

    return (
        <>
            {from !== null && (
                <iframe title={__('Companion')} src={'/admin/companion?panel=1&on=' + encodeURIComponent(from)} hidden={!open}
                    className="bg-background fixed end-4 bottom-20 z-50 h-[min(36rem,calc(100vh-7rem))] w-[min(26rem,calc(100vw-2rem))] rounded-lg border shadow-xl" />
            )}
            <Button type="button" size="icon" className="fixed end-4 bottom-4 z-50 size-12 rounded-full shadow-lg" aria-label={__('Companion')} aria-expanded={open}
                onClick={() => { if (from !== path) setFrom(path); setOpen(!open); }}>
                {open ? <X /> : <Sparkles />}
            </Button>
        </>
    );
}
