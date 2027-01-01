import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

type Found = { kind: string; label: string; url: string };

/** One box that finds any screen, page or person. Opened by its button or Ctrl+K. */
export function AdminSearch() {
    const [open, setOpen] = useState(false);
    const [term, setTerm] = useState('');
    const [found, setFound] = useState<Found[]>([]);
    const [at, setAt] = useState(0);

    useEffect(() => {
        const key = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); setOpen(true); }
        };
        document.addEventListener('keydown', key);

        return () => document.removeEventListener('keydown', key);
    }, []);

    useEffect(() => {
        if (!open) return;

        const timer = setTimeout(() => {
            api<{ found: Found[] }>('/admin/search?' + new URLSearchParams({ q: term })).then((data) => { setFound(data.found); setAt(0); }).catch(() => setFound([]));
        }, 200);

        return () => clearTimeout(timer);
    }, [term, open]);

    const go = (one?: Found) => {
        if (!one) return;
        setOpen(false);
        setTerm('');
        router.visit(one.url);
    };

    return (
        <>
            <Button variant="ghost" size="sm" onClick={() => setOpen(true)} title="Ctrl+K" aria-label={__('Search')}><Search /> <span className="hidden sm:inline">{__('Search')}</span></Button>
            {open && (
                <Modal open onClose={() => setOpen(false)} title={__('Search')}>
                    <div className="grid gap-2">
                        <Input type="search" autoFocus value={term} placeholder={__('A page, a person, a screen…')} aria-label={__('Search')} onChange={(e) => setTerm(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'ArrowDown') { e.preventDefault(); setAt(Math.min(at + 1, found.length - 1)); }
                                if (e.key === 'ArrowUp') { e.preventDefault(); setAt(Math.max(at - 1, 0)); }
                                if (e.key === 'Enter') { e.preventDefault(); go(found[at]); }
                            }} />
                        <ul className="max-h-80 overflow-y-auto">
                            {found.map((one, i) => (
                                <li key={one.kind + one.url + i}>
                                    <button type="button" className={`hover:bg-muted flex w-full justify-between gap-3 rounded-md px-2 py-2 text-start text-sm ${i === at ? 'bg-muted' : ''}`} onClick={() => go(one)}>
                                        <span className="truncate">{one.label}</span><span className="text-muted-foreground shrink-0">{one.kind}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                        {found.length === 0 && <p className="text-muted-foreground text-sm">{__('Nothing matches. Change the search.')}</p>}
                    </div>
                </Modal>
            )}
        </>
    );
}
