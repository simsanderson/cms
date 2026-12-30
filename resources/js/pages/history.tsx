import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Confirm } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

type Line = { kind: 'same' | 'added' | 'removed'; text: string };
type Version = { id: number; when: string; who: string | null; first: boolean; changes: { label: string; lines: Line[] }[] };
type Props = { title: string; back: string; restore: string; view: string | null; versions: Version[] };

export default function History({ title, back, restore, view, versions }: Props) {
    const [asking, setAsking] = useState<number | null>(null);

    return (
        <div className="grid max-w-3xl gap-4">
            <Head title={__('History')} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold break-words">{__('History of :name', { name: title })}</h1>
                <Button asChild variant="ghost"><Link href={back}>{__('Back')}</Link></Button>
            </div>
            <p className="text-muted-foreground text-sm">{__('Each save, newest first, with what it changed. Red was taken out, green was put in.')}</p>
            {versions.length === 0 && <p className="text-sm">{__('Nothing has been saved since history began.')}</p>}
            {versions.map((one, i) => (
                <section key={one.id} className="grid gap-2 rounded-lg border p-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="me-auto text-sm font-medium">{one.when}{one.who ? ' · ' + one.who : ''}{i === 0 ? ' · ' + __('As it is now') : ''}</h2>
                        {view && <Button asChild size="sm" variant="ghost"><a href={`${view}/${one.id}`} target="_blank" rel="noopener">{__('View')}</a></Button>}
                        {i > 0 && <Button type="button" size="sm" variant="outline" onClick={() => setAsking(one.id)}>{__('Bring back')}</Button>}
                    </div>
                    {one.first && <p className="text-muted-foreground text-sm">{__('The first version kept.')}</p>}
                    {!one.first && one.changes.length === 0 && <p className="text-muted-foreground text-sm">{__('No words changed.')}</p>}
                    {one.changes.map((part) => (
                        <details key={part.label} open={i === 0} className="text-sm">
                            <summary className="cursor-pointer font-medium">{part.label}</summary>
                            <div className="mt-1 grid gap-0.5">
                                {part.lines.map((line, at) => (
                                    <p key={at} className={'rounded px-2 py-0.5 break-words ' + (line.kind === 'added' ? 'bg-green-500/15' : line.kind === 'removed' ? 'bg-red-500/15 line-through' : 'text-muted-foreground')}>
                                        {line.kind !== 'same' && <span className="sr-only">{line.kind === 'added' ? __('Added:') : __('Removed:')} </span>}
                                        {line.text}
                                    </p>
                                ))}
                            </div>
                        </details>
                    ))}
                </section>
            ))}
            <Confirm open={asking !== null} title={__('Bring back')} question={__('The words go back to how they were then, at once. What is there now stays in the history.')}
                onClose={() => setAsking(null)} onYes={() => { router.post(`${restore}/${asking}`, {}, { preserveScroll: true }); setAsking(null); }} />
        </div>
    );
}
