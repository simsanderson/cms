import { useCallback, useEffect, useRef, useState } from 'react';
import type { Design } from '@/components/design-fields';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

/** Changes laid over a set of values, as the server does it. */
export const layer = (under: Design, changes: Design): Design => Object.fromEntries(Object.entries(under).map(([group, values]) => [group, typeof values !== 'object' ? values
    : Object.fromEntries(Object.entries(values).map(([key, value]) => {
        const change = changes[group]?.[key];
        if (change === undefined || change === null) return [key, value];
        return [key, group === 'color' ? [change[0] || value[0], change[1] || value[1]] : change];
    }))]));

/** A real page of the site, wearing what is on the form before it is saved. */
export function DesignPreview({ url, tokens }: { url: string; tokens: Design }) {
    const frame = useRef<HTMLIFrameElement>(null);
    const [dark, setDark] = useState(false);

    const dress = useCallback(() => {
        const root = frame.current?.contentDocument?.documentElement;
        if (!root) return;
        for (const [group, values] of Object.entries(tokens)) {
            if (typeof values !== 'object') continue;
            for (const [key, value] of Object.entries(values)) {
                root.style.setProperty(`--${group}-${key}`, Array.isArray(value) ? value[dark ? 1 : 0] : String(value));
            }
        }
        root.style.colorScheme = dark ? 'dark' : 'light';
    }, [tokens, dark]);

    useEffect(dress, [dress]);

    return (
        <div className="bg-card grid gap-2 rounded-md border p-2">
            <div className="flex items-center gap-2">
                <span className="me-auto text-sm font-medium">{__('Live preview')}</span>
                {[false, true].map((mode) => (
                    <Button key={String(mode)} type="button" size="sm" variant={dark === mode ? 'default' : 'outline'} aria-pressed={dark === mode} onClick={() => setDark(mode)}>{mode ? __('Dark') : __('Light')}</Button>
                ))}
            </div>
            <iframe ref={frame} src={url} title={__('Live preview')} onLoad={dress} className="h-72 w-full rounded border" />
        </div>
    );
}
