import { useEffect, useState } from 'react';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

type Found = { kind: string; label: string; url: string };

/** An address box that also finds pages, posts, events and files of the site by name. */
export function LinkInput({ value, onChange, ...rest }: { value: string; onChange: (url: string) => void } & Omit<React.ComponentProps<typeof Input>, 'value' | 'onChange'>) {
    const [open, setOpen] = useState(false);
    const [found, setFound] = useState<Found[]>([]);
    // An address already written out is left alone.
    const looking = open && !/^(https?:|mailto:|tel:|#|\/)/i.test(value);

    useEffect(() => {
        if (!looking) return;

        const timer = setTimeout(() => {
            api<{ found: Found[] }>('/admin/links?' + new URLSearchParams({ q: value })).then((data) => setFound(data.found)).catch(() => setFound([]));
        }, 200);

        return () => clearTimeout(timer);
    }, [value, looking]);

    return (
        <div onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node)) setOpen(false); }}>
            <Input {...rest} value={value} autoComplete="off" placeholder={__('Type a page name or paste an address')} onFocus={() => setOpen(true)} onChange={(e) => { setOpen(true); onChange(e.target.value); }} />
            {looking && found.length > 0 && (
                <ul className="bg-background mt-1 max-h-52 overflow-y-auto rounded-md border text-sm">
                    {found.map((one) => (
                        <li key={one.url}>
                            <button type="button" className="hover:bg-muted flex w-full justify-between gap-3 px-2 py-1.5 text-start" onClick={() => { onChange(one.url); setOpen(false); }}>
                                <span className="truncate">{one.label}</span><span className="text-muted-foreground shrink-0">{one.kind}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
